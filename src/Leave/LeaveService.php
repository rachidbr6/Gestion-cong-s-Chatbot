<?php

declare(strict_types=1);

namespace Conges\Leave;

use Conges\Clock\Clock;
use Conges\Database\Db;
use Conges\Domain\LeaveRequest;
use Conges\Domain\Role;
use Conges\Domain\Status;
use Conges\Domain\User;
use Conges\Errors\HttpError;
use Conges\Errors\ValidationFailed;
use Conges\Repository\AuditLog;
use Conges\Repository\LeaveRepository;
use Conges\Repository\LedgerRepository;
use Conges\Repository\NotificationRepository;
use Conges\Repository\OrgRepository;
use Conges\Repository\UserRepository;
use Conges\Support\Dates;

/** Cycle de vie d'une demande : dépôt, validation niveau par niveau, rejet, annulation. */
final class LeaveService
{
    public function __construct(
        private readonly Db $db,
        private readonly Clock $clock,
        private readonly LeavePolicy $policy,
        private readonly ApprovalRouter $router,
        private readonly LeaveRepository $leaves,
        private readonly LedgerRepository $ledger,
        private readonly AuditLog $audit,
        private readonly NotificationRepository $notifications,
        private readonly UserRepository $users,
        private readonly OrgRepository $org,
    ) {
    }

    public function preview(User $user, LeaveDraft $draft): Assessment
    {
        return $this->policy->assess($user, $draft);
    }

    public function submit(User $user, LeaveDraft $draft): LeaveRequest
    {
        $assessment = $this->policy->assess($user, $draft);
        if (!$assessment->ok()) {
            throw new ValidationFailed($assessment->errors);
        }
        ['chain' => $chain, 'skipped' => $skipped] = $this->router->chainFor($user, $draft->type);

        return $this->db->transaction(function () use ($user, $draft, $assessment, $chain, $skipped): LeaveRequest {
            $now = $this->clock->now();
            $id = $this->leaves->insert([
                'user_id' => $user->id,
                'type' => $draft->type->value,
                'subtype' => $draft->subtype,
                'start_date' => Dates::iso($assessment->start),
                'end_date' => Dates::iso($assessment->end),
                'event_date' => $draft->eventDate === null ? null : Dates::iso($draft->eventDate),
                'days' => $assessment->days,
                'reason' => $draft->reason,
                'certificate' => $draft->certificate ? 1 : 0,
                'status' => Status::EnAttente->value,
                'stage' => $chain[0]->value,
                'chain' => implode(',', array_map(static fn (Role $r): string => $r->value, $chain)),
                'created_at' => Dates::stamp($now),
                'updated_at' => Dates::stamp($now),
                'decided_at' => null,
            ]);
            $this->audit->record('demande_soumise', $now, $user->id, $id, $user->id, $chain[0]->value, null, [
                'jours' => $assessment->days,
                'avertissements' => $assessment->warnings,
            ]);
            foreach ($skipped as $level) {
                $this->audit->record('niveau_vacant', $now, null, $id, $user->id, $level->value, 'Aucun titulaire : demande transmise au niveau suivant.');
            }
            $request = $this->require($id);
            $this->notifyApprovers($user, $request, sprintf(
                'Nouvelle demande de %s : %s.',
                $user->fullName(),
                $this->describe($request),
            ));
            if (!$draft->type->isHierarchical()) {
                $head = $this->org->headOfService($user);
                if ($head !== null) {
                    $this->notifications->add($head->id, sprintf('Pour information : %s a déclaré un %s.', $user->fullName(), $this->describe($request)), $now, $id);
                }
            }

            return $request;
        });
    }

    public function decide(User $actor, int $requestId, string $decision, ?string $comment): LeaveRequest
    {
        $request = $this->leaves->find($requestId) ?? throw HttpError::notFound('Demande introuvable.');
        $requester = $this->users->find($request->userId) ?? throw HttpError::notFound('Agent introuvable.');
        if (!$request->isPending()) {
            throw HttpError::conflict('Cette demande a déjà été traitée.');
        }
        if (!$this->router->canAct($actor, $request, $requester)) {
            throw HttpError::forbidden("Cette demande n'est pas à votre niveau de validation.");
        }
        $comment = $comment === null ? '' : trim($comment);
        $comment = $comment === '' ? null : mb_substr($comment, 0, 500);

        return match ($decision) {
            'rejeter' => $this->reject($actor, $request, $requester, $comment),
            'valider' => $this->approve($actor, $request, $requester, $comment),
            default => throw new ValidationFailed(['Décision inconnue.']),
        };
    }

    public function cancel(User $actor, int $requestId): LeaveRequest
    {
        $request = $this->leaves->find($requestId) ?? throw HttpError::notFound('Demande introuvable.');
        if ($request->userId !== $actor->id && $actor->role !== Role::Rh) {
            throw HttpError::forbidden('Seul le demandeur ou les RH peuvent annuler cette demande.');
        }
        $requester = $this->users->find($request->userId) ?? throw HttpError::notFound('Agent introuvable.');
        $now = $this->clock->now();

        if ($request->isPending()) {
            return $this->db->transaction(function () use ($actor, $request, $requester, $now): LeaveRequest {
                if (!$this->leaves->transition($request->id, $request->stage, Status::Annulee, null, $now, true)) {
                    throw HttpError::conflict('La demande vient de changer de statut : rechargez la page.');
                }
                $this->audit->record('demande_annulee', $now, $actor->id, $request->id, $requester->id, $request->stage?->value);
                $this->notifyApprovers($requester, $request, sprintf('%s a annulé sa demande : %s.', $requester->fullName(), $this->describe($request)));

                return $this->require($request->id);
            });
        }

        if ($request->status === Status::Approuvee && $request->start > $this->clock->today()) {
            return $this->db->transaction(function () use ($actor, $request, $requester, $now): LeaveRequest {
                if (!$this->leaves->cancelApproved($request->id, $now)) {
                    throw HttpError::conflict('La demande vient de changer de statut : rechargez la page.');
                }
                $kind = $request->type->debits();
                if ($kind !== null) {
                    $this->ledger->add($requester->id, $kind, $request->days, 'Annulation : ' . $this->ledgerLabel($request), $now, $request->id, $actor->id);
                }
                $this->audit->record('demande_annulee', $now, $actor->id, $request->id, $requester->id, null, 'Annulation après approbation, jours recrédités.');
                foreach ($this->users->withRole(Role::Rh) as $rh) {
                    if ($rh->id !== $actor->id) {
                        $this->notifications->add($rh->id, sprintf('%s a annulé un congé approuvé : %s.', $requester->fullName(), $this->describe($request)), $now, $request->id);
                    }
                }
                $head = $this->org->headOfService($requester);
                if ($head !== null) {
                    $this->notifications->add($head->id, sprintf('Congé annulé : %s, %s.', $requester->fullName(), $this->describe($request)), $now, $request->id);
                }

                return $this->require($request->id);
            });
        }

        throw new ValidationFailed(['Une demande déjà commencée ou close ne peut plus être annulée : contactez les RH.']);
    }

    private function reject(User $actor, LeaveRequest $request, User $requester, ?string $comment): LeaveRequest
    {
        if ($comment === null) {
            throw new ValidationFailed(["Indiquez le motif du rejet : il sera communiqué à l'agent."]);
        }

        return $this->db->transaction(function () use ($actor, $request, $requester, $comment): LeaveRequest {
            $now = $this->clock->now();
            if (!$this->leaves->transition($request->id, $request->stage, Status::Rejetee, null, $now, true)) {
                throw HttpError::conflict('La demande vient de changer de statut : rechargez la page.');
            }
            $this->audit->record('demande_rejetee', $now, $actor->id, $request->id, $requester->id, $request->stage?->value, $comment);
            $this->notifications->add($requester->id, sprintf(
                'Votre demande (%s) a été rejetée par %s : « %s »',
                $this->describe($request),
                $actor->fullName(),
                $comment,
            ), $now, $request->id);

            return $this->require($request->id);
        });
    }

    private function approve(User $actor, LeaveRequest $request, User $requester, ?string $comment): LeaveRequest
    {
        return $this->db->transaction(function () use ($actor, $request, $requester, $comment): LeaveRequest {
            $now = $this->clock->now();
            $next = $request->nextStage();

            if ($next !== null) {
                if (!$this->leaves->transition($request->id, $request->stage, Status::EnAttente, $next, $now, false)) {
                    throw HttpError::conflict('La demande vient de changer de statut : rechargez la page.');
                }
                $this->audit->record('niveau_valide', $now, $actor->id, $request->id, $requester->id, $request->stage?->value, $comment);
                $updated = $this->require($request->id);
                $this->notifyApprovers($requester, $updated, sprintf(
                    'Demande de %s à valider : %s (déjà validée par %s).',
                    $requester->fullName(),
                    $this->describe($updated),
                    $actor->fullName(),
                ));
                $this->notifications->add($requester->id, sprintf(
                    'Votre demande (%s) a été validée par %s. Elle est transmise au %s.',
                    $this->describe($updated),
                    $actor->fullName(),
                    $next->stageLabel(),
                ), $now, $request->id);

                return $updated;
            }

            $kind = $request->type->debits();
            if ($kind !== null) {
                $balance = $this->ledger->balance($requester->id, $kind);
                if ($balance + 1e-9 < $request->days) {
                    throw new ValidationFailed([sprintf(
                        "Solde insuffisant au moment de l'approbation : %s %s, %s au relevé.",
                        Dates::plural($request->days, 'jour'),
                        Dates::agree($request->days, 'demandé', 'demandés'),
                        Dates::number($balance),
                    )]);
                }
            }
            if (!$this->leaves->transition($request->id, $request->stage, Status::Approuvee, null, $now, true)) {
                throw HttpError::conflict('La demande vient de changer de statut : rechargez la page.');
            }
            if ($kind !== null) {
                $this->ledger->add($requester->id, $kind, -$request->days, $this->ledgerLabel($request), $now, $request->id, $actor->id);
            }
            $this->audit->record('demande_approuvee', $now, $actor->id, $request->id, $requester->id, $request->stage?->value, $comment);
            $this->notifications->add($requester->id, sprintf('Votre demande (%s) est approuvée. Bon congé !', $this->describe($request)), $now, $request->id);
            $head = $this->org->headOfService($requester);
            if ($head !== null && $head->id !== $actor->id) {
                $this->notifications->add($head->id, sprintf('Absence confirmée : %s, %s.', $requester->fullName(), $this->describe($request)), $now, $request->id);
            }

            return $this->require($request->id);
        });
    }

    private function notifyApprovers(User $requester, LeaveRequest $request, string $message): void
    {
        if ($request->stage === null) {
            return;
        }
        foreach ($this->router->approversFor($requester, $request->stage) as $approver) {
            $this->notifications->add($approver->id, $message, $this->clock->now(), $request->id);
        }
    }

    private function describe(LeaveRequest $request): string
    {
        return sprintf(
            '%s %s, %s',
            mb_strtolower($request->type->label()),
            $request->period(),
            Dates::plural($request->days, 'jour'),
        );
    }

    private function ledgerLabel(LeaveRequest $request): string
    {
        return sprintf('%s %s (demande n° %d)', $request->type->label(), $request->period(), $request->id);
    }

    private function require(int $id): LeaveRequest
    {
        return $this->leaves->find($id) ?? throw HttpError::notFound('Demande introuvable.');
    }
}
