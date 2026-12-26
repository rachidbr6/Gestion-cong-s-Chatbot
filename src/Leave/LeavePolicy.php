<?php

declare(strict_types=1);

namespace Conges\Leave;

use Conges\Calendar\Holiday;
use Conges\Calendar\WorkingDays;
use Conges\Clock\Clock;
use Conges\Config;
use Conges\Domain\LeaveType;
use Conges\Domain\User;
use Conges\Repository\LeaveRepository;
use Conges\Repository\LedgerRepository;
use Conges\Support\Dates;

/**
 * Règles de dépôt d'une demande. Chaque règle produit soit une erreur
 * (la demande ne peut pas être déposée), soit un avertissement (déposée,
 * mais signalé aux valideurs).
 */
final class LeavePolicy
{
    public function __construct(
        private readonly Config $config,
        private readonly Clock $clock,
        private readonly WorkingDays $workingDays,
        private readonly LeaveRepository $leaves,
        private readonly LedgerRepository $ledger,
    ) {
    }

    public function assess(User $user, LeaveDraft $draft, ?int $exceptRequestId = null): Assessment
    {
        $errors = [];
        $warnings = [];
        $today = $this->clock->today();
        $type = $draft->type;
        $start = $draft->start;

        // Maternité : la fin découle de la durée légale (14 semaines).
        $end = $type === LeaveType::Maternite
            ? $start->modify('+' . ($this->config->int('leave.maternity_weeks', 14) * 7 - 1) . ' days')
            : ($draft->end ?? $start);

        if ($end < $start) {
            $errors[] = 'La date de fin précède la date de début.';
            $end = $start;
        }

        $breakdown = $this->workingDays->breakdown($start, $end);
        $days = $type->countsCalendarDays() ? $breakdown['calendar'] : $breakdown['working'];

        if ($breakdown['calendar'] > 366) {
            $errors[] = "Une demande ne peut pas dépasser un an : découpez-la en plusieurs périodes.";
        }
        if ($days === 0) {
            $errors[] = 'La période ne contient aucun jour ouvré (week-end ou jours fériés).';
        }

        // Date de début : pas de dépôt rétroactif, sauf l'arrêt maladie déclaré sous 48 heures.
        if ($start < $today) {
            $backdate = $this->config->int('leave.sick_backdate_days', 2);
            if ($type !== LeaveType::Maladie) {
                $errors[] = 'La date de début est déjà passée.';
            } elseif (Dates::diffDays($start, $today) > $backdate) {
                $errors[] = sprintf(
                    "Un arrêt maladie se déclare au plus tard %d heures après son début : remettez le certificat aux RH, qui l'enregistreront.",
                    $backdate * 24,
                );
            }
        }

        // Jours fériés religieux : non saisis ou prévisionnels.
        for ($year = (int) $start->format('Y'); $year <= (int) $end->format('Y'); $year++) {
            if (!$this->workingDays->calendar()->hasReligiousDates($year)) {
                $warnings[] = "Les fêtes religieuses de $year ne sont pas encore saisies : le décompte pourra être ajusté par les RH.";
            }
        }
        $provisional = count(array_filter($breakdown['holidays'], static fn (Holiday $holiday): bool => !$holiday->confirmed));
        if ($provisional > 0) {
            $warnings[] = $provisional === 1
                ? 'Un jour férié de la période est prévisionnel : le décompte sera ajusté si sa date change.'
                : sprintf('%d jours fériés de la période sont prévisionnels : le décompte sera ajusté si leurs dates changent.', $provisional);
        }

        // Chevauchement avec une demande en attente ou approuvée.
        foreach ($this->leaves->overlapping($user->id, $start, $end, $exceptRequestId) as $other) {
            $errors[] = sprintf(
                'Vous avez déjà une demande sur cette période : %s %s (%s).',
                mb_strtolower($other->type->label()),
                $other->period(),
                mb_strtolower($other->status->label()),
            );
        }

        $balance = null;
        $engaged = null;
        $kind = $type->debits();
        if ($kind !== null) {
            $balance = $this->ledger->balance($user->id, $kind);
            $engaged = (float) $this->leaves->pendingDays($user->id, $kind);
            if ($exceptRequestId !== null) {
                $current = $this->leaves->find($exceptRequestId);
                if ($current !== null && $current->isPending() && $current->type->debits() === $kind) {
                    $engaged -= $current->days;
                }
            }
            $available = $balance - $engaged;
            if ($days > $available + 1e-9) {
                $errors[] = $engaged > 0
                    ? sprintf(
                        'Solde insuffisant : %s %s, %s %s (%s au relevé, dont %s déjà %s dans des demandes en attente).',
                        Dates::plural($days, 'jour'),
                        Dates::agree($days, 'demandé', 'demandés'),
                        Dates::number(max(0, $available)),
                        Dates::agree(max(0, $available), 'disponible', 'disponibles'),
                        Dates::number($balance),
                        Dates::number($engaged),
                        Dates::agree($engaged, 'engagé', 'engagés'),
                    )
                    : sprintf('Solde insuffisant : %s %s, %s %s.', Dates::plural($days, 'jour'), Dates::agree($days, 'demandé', 'demandés'), Dates::number(max(0, $balance)), Dates::agree(max(0, $balance), 'disponible', 'disponibles'));
            }
        }

        match ($type) {
            LeaveType::Annuel => $this->annual($user, $start, $today, $errors, $warnings),
            LeaveType::Maladie => $this->sick($draft, $days, $errors),
            LeaveType::Naissance => $this->birth($draft, $start, $days, $errors),
            LeaveType::EvenementFamilial => $this->familyEvent($draft, $days, $errors),
            LeaveType::Pelerinage => $this->pilgrimage($user, $exceptRequestId, $errors),
            LeaveType::SansSolde => $this->unpaid($draft, $errors),
            default => null,
        };

        return new Assessment(
            $draft,
            $start,
            $end,
            $days,
            $breakdown['calendar'],
            $breakdown['holidays'],
            array_values(array_unique($errors)),
            array_values(array_unique($warnings)),
            $balance,
            $engaged,
        );
    }

    /**
     * @param list<string> $errors
     * @param list<string> $warnings
     */
    private function annual(User $user, \DateTimeImmutable $start, \DateTimeImmutable $today, array &$errors, array &$warnings): void
    {
        $months = $this->config->int('leave.seniority_months', 6);
        $opensOn = $user->hiredOn->modify('+' . $months . ' months');
        if ($start < $opensOn) {
            $errors[] = sprintf(
                "Le congé annuel est ouvert après %d mois d'ancienneté, soit à partir du %s.",
                $months,
                Dates::short($opensOn),
            );
        }
        $notice = $this->config->int('leave.notice_days', 7);
        $lead = Dates::diffDays($today, $start);
        if ($lead >= 0 && $lead < $notice) {
            $warnings[] = sprintf(
                'Préavis court : le congé commence %s (%d jours conseillés).',
                $lead === 0 ? "aujourd'hui" : 'dans ' . Dates::plural($lead, 'jour'),
                $notice,
            );
        }
    }

    /** @param list<string> $errors */
    private function sick(LeaveDraft $draft, int $days, array &$errors): void
    {
        $threshold = $this->config->int('leave.sick_certificate_after_days', 4);
        if ($days > $threshold && !$draft->certificate) {
            $errors[] = sprintf(
                "Au-delà de %d jours d'arrêt, un certificat médical est exigé : cochez la case une fois le certificat remis aux RH.",
                $threshold,
            );
        }
    }

    /** @param list<string> $errors */
    private function birth(LeaveDraft $draft, \DateTimeImmutable $start, int $days, array &$errors): void
    {
        $allowed = $this->config->int('leave.birth_days', 3);
        $window = $this->config->int('leave.birth_window_days', 30);
        if ($draft->eventDate === null) {
            $errors[] = 'Indiquez la date de naissance.';
        } else {
            $delay = Dates::diffDays($draft->eventDate, $start);
            if ($delay < 0 || $delay > $window) {
                $errors[] = sprintf('Le congé de naissance se prend dans les %d jours qui suivent la naissance.', $window);
            }
        }
        if ($days > $allowed) {
            $errors[] = sprintf('Le congé de naissance est de %s.', Dates::plural($allowed, 'jour'));
        }
    }

    /** @param list<string> $errors */
    private function familyEvent(LeaveDraft $draft, int $days, array &$errors): void
    {
        $events = $this->config->array('leave.family_events');
        $event = $draft->subtype !== null ? ($events[$draft->subtype] ?? null) : null;
        if (!is_array($event)) {
            $errors[] = "Précisez l'événement familial.";

            return;
        }
        $allowed = (int) ($event['days'] ?? 0);
        if ($days > $allowed) {
            $errors[] = sprintf('%s : %s au maximum.', (string) ($event['label'] ?? ''), Dates::plural($allowed, 'jour'));
        }
    }

    /** @param list<string> $errors */
    private function pilgrimage(User $user, ?int $exceptRequestId, array &$errors): void
    {
        if ($this->leaves->hasApproved($user->id, LeaveType::Pelerinage, $exceptRequestId)) {
            $errors[] = "Le congé de pèlerinage n'est accordé qu'une fois dans la carrière.";
        }
    }

    /** @param list<string> $errors */
    private function unpaid(LeaveDraft $draft, array &$errors): void
    {
        if ($draft->reason === null || mb_strlen($draft->reason) < 5) {
            $errors[] = 'Précisez le motif du congé sans solde.';
        }
    }
}
