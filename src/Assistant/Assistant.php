<?php

declare(strict_types=1);

namespace Conges\Assistant;

use Conges\Calendar\WorkingDays;
use Conges\Clock\Clock;
use Conges\Config;
use Conges\Domain\LeaveRequest;
use Conges\Domain\LeaveType;
use Conges\Domain\Role;
use Conges\Domain\Status;
use Conges\Domain\User;
use Conges\Errors\ValidationFailed;
use Conges\Leave\ApprovalRouter;
use Conges\Leave\Balances;
use Conges\Repository\AuditLog;
use Conges\Repository\LeaveRepository;
use Conges\Repository\UserRepository;
use Conges\Stats\StatsService;
use Conges\Support\Dates;
use DateTimeImmutable;

/**
 * Assistant congés : l'intention est détectée par le classifieur, la réponse
 * est construite à partir des données de l'agent connecté (relevé de solde,
 * demandes, circuit de validation, calendrier) et de la configuration.
 *
 * Les questions ne sont ni journalisées ni conservées.
 */
final class Assistant
{
    public const MAX_LENGTH = 300;

    /** Libellés des intentions, utilisés pour les suggestions cliquables. */
    public const LABELS = [
        'salutation' => 'Ce que je sais faire',
        'remerciement' => 'Merci',
        'solde' => 'Mon solde',
        'statut_demande' => 'Où en est ma demande',
        'circuit' => 'Qui valide ma demande',
        'procedure' => 'Faire une demande',
        'types' => 'Les types de congés',
        'annuel' => 'Le congé annuel',
        'maladie' => 'Le congé de maladie',
        'maternite' => 'Le congé de maternité',
        'naissance' => 'Le congé de naissance',
        'evenement_familial' => 'Les événements familiaux',
        'pelerinage' => 'Le congé de pèlerinage',
        'recuperation' => 'La récupération',
        'sans_solde' => 'Le congé sans solde',
        'annulation' => 'Annuler une demande',
        'delais' => 'Délais et préavis',
        'contact_rh' => 'Contacter les RH',
        'jours_feries' => 'Les jours fériés',
        'calcul_jours' => 'Compter des jours ouvrés',
        'hors_sujet' => 'Autre question',
    ];

    private const NOT_SUGGESTED = [IntentClassifier::OUT_OF_SCOPE, 'salutation', 'remerciement'];

    public function __construct(
        private readonly IntentClassifier $classifier,
        private readonly Clock $clock,
        private readonly Config $config,
        private readonly Balances $balances,
        private readonly LeaveRepository $leaves,
        private readonly AuditLog $audit,
        private readonly ApprovalRouter $router,
        private readonly UserRepository $users,
        private readonly WorkingDays $workingDays,
        private readonly StatsService $stats,
        private readonly string $basePath = '',
    ) {
    }

    /**
     * @param string|null $intent intention choisie par l'agent (suggestion cliquée) : pas de classification
     */
    public function answer(User $user, string $question, ?string $intent = null): Reply
    {
        $question = trim(mb_substr($question, 0, self::MAX_LENGTH));
        $today = $this->clock->today();
        if ($intent !== null && isset(self::LABELS[$intent])) {
            return $this->respond($intent, $user, $question, $today);
        }
        if ($question === '') {
            return $this->respond('salutation', $user, $question, $today);
        }

        $result = $this->classifier->classify($question, $today);
        if ($result['decision'] === 'fallback') {
            return $this->fallback();
        }
        $best = $result['best'];
        $second = $result['second'];
        if ($result['decision'] === 'clarify' && $second !== null) {
            return new Reply('clarification', 'clarify', ['Je préfère vérifier avant de répondre. Votre question porte sur :'], [], [
                $this->chip($best, $question),
                $this->chip($second, $question),
            ]);
        }

        $reply = $this->respond($best, $user, $question, $today);
        if ($second !== null && $result['secondConfidence'] >= 0.12 && !in_array($second, self::NOT_SUGGESTED, true)) {
            $reply = $reply->withChip($this->chip($second, $question));
        }

        return $reply;
    }

    private function respond(string $intent, User $user, string $question, DateTimeImmutable $today): Reply
    {
        return match ($intent) {
            'salutation' => $this->welcome($user, $today),
            'remerciement' => new Reply($intent, 'answer', ['Avec plaisir. Une autre question sur vos congés ?'], [], $this->starters($today)),
            'solde' => $this->balance($user, $today),
            'statut_demande' => $this->status($user),
            'circuit' => $this->circuit($user),
            'procedure' => $this->procedure(),
            'types' => $this->types(),
            'annuel' => $this->annual($user, $today),
            'maladie' => $this->sick(),
            'maternite' => $this->maternity(),
            'naissance' => $this->birth(),
            'evenement_familial' => $this->familyEvents(),
            'pelerinage' => $this->pilgrimage($user),
            'recuperation' => $this->recovery($user),
            'sans_solde' => $this->unpaid($user),
            'annulation' => $this->cancellation($user, $today),
            'delais' => $this->delays($today),
            'contact_rh' => $this->contact(),
            'jours_feries' => $this->holidays($question, $today),
            'calcul_jours' => $this->count($user, $question, $today),
            default => $this->fallback(),
        };
    }

    private function welcome(User $user, DateTimeImmutable $today): Reply
    {
        return new Reply('salutation', 'answer', [
            sprintf(
                'Bonjour %s. Je réponds à partir de vos données : solde, suivi de vos demandes, circuit de validation, règles de chaque congé, jours fériés et décompte des jours ouvrés.',
                $user->firstName,
            ),
            'Vos questions ne sont pas enregistrées.',
        ], [], $this->starters($today));
    }

    private function fallback(): Reply
    {
        return new Reply(IntentClassifier::OUT_OF_SCOPE, 'fallback', [
            'Je réponds uniquement aux questions sur les congés : solde, demandes, règles, jours fériés.',
            sprintf(
                'Pour toute autre question, les RH sont joignables au %s ou à %s.',
                $this->config->string('hr_contact.phone'),
                $this->config->string('hr_contact.email'),
            ),
        ], [], [
            $this->chip('solde'),
            $this->chip('types'),
            $this->chip('contact_rh'),
        ]);
    }

    private function balance(User $user, DateTimeImmutable $today): Reply
    {
        $annual = $this->balances->of($user->id, 'annuel');
        $recovery = $this->balances->of($user->id, 'recuperation');
        $paragraphs = [$annual['engaged'] > 0
            ? sprintf(
                'Votre relevé affiche %s de congé annuel, dont %s %s par vos demandes en attente : %s %s.',
                $this->days($annual['balance']),
                $this->days($annual['engaged']),
                Dates::agree($annual['engaged'], 'réservé', 'réservés'),
                $this->days($annual['available']),
                Dates::agree($annual['available'], 'reste disponible', 'restent disponibles'),
            )
            : sprintf('Vous disposez de %s de congé annuel.', $this->days($annual['available']))];
        if ($recovery['balance'] > 0) {
            $paragraphs[] = sprintf('Votre compteur de récupération est de %s.', $this->days($recovery['available']));
        }
        $eligible = $this->eligibleFrom($user);
        if ($eligible > $today) {
            $paragraphs[] = sprintf(
                "Le congé annuel peut être posé après %d mois d'ancienneté, soit à partir du %s.",
                $this->config->int('leave.seniority_months', 6),
                Dates::dayMonthYear($eligible),
            );
        }

        return new Reply('solde', 'answer', $paragraphs, [
            ['Au relevé', $this->days($annual['balance'])],
            ['Réservés par des demandes en attente', $this->days($annual['engaged'])],
            ['Disponibles', $this->days($annual['available'])],
            ['Récupération disponible', $this->days($recovery['available'])],
            ['Droits annuels', sprintf('%s (%s)', $this->days($this->entitlement($user)), mb_strtolower($user->contract->label()))],
        ], [$this->chip('calcul_jours'), $this->chip('procedure')], $this->link('Voir mon relevé', '/tableau-de-bord#releve'));
    }

    private function status(User $user): Reply
    {
        $requests = $this->leaves->forUser($user->id, 30);
        if ($requests === []) {
            return new Reply('statut_demande', 'answer', ["Vous n'avez encore déposé aucune demande de congé."], [], [
                $this->chip('procedure'),
            ], $this->link('Faire une demande', '/tableau-de-bord#nouvelle-demande'));
        }
        $pending = array_values(array_filter($requests, static fn (LeaveRequest $r): bool => $r->isPending()));
        $request = $pending[0] ?? $requests[0];
        $what = sprintf('%s %s (%s)', mb_strtolower($request->type->label()), $request->period(), $this->days($request->days));
        $history = $this->audit->forRequest($request->id);
        $facts = [];
        $paragraphs = [];

        switch ($request->status) {
            case Status::EnAttente:
                $stage = $request->stage ?? Role::Rh;
                $names = $this->names($this->router->approversFor($user, $stage));
                $paragraphs[] = sprintf('Votre demande de %s attend la décision du %s (%s).', $what, $stage->stageLabel(), $names);
                $facts = $this->steps($request, $history);
                break;
            case Status::Approuvee:
                $paragraphs[] = sprintf(
                    'Votre demande de %s a été approuvée le %s.%s',
                    $what,
                    Dates::dayMonthYear($request->decidedAt ?? $request->updatedAt),
                    $request->type->debits() !== null ? ' Les jours ont été débités de votre solde.' : '',
                );
                $facts = $this->steps($request, $history);
                break;
            case Status::Rejetee:
                $rejection = $this->lastEvent($history, 'demande_rejetee');
                $paragraphs[] = sprintf(
                    'Votre demande de %s a été rejetée le %s%s.',
                    $what,
                    Dates::dayMonthYear($request->decidedAt ?? $request->updatedAt),
                    $rejection !== null && $rejection['first_name'] !== null ? ' par ' . $rejection['first_name'] . ' ' . $rejection['last_name'] : '',
                );
                if ($rejection !== null && is_string($rejection['comment']) && $rejection['comment'] !== '') {
                    $paragraphs[] = 'Motif : « ' . $rejection['comment'] . ' »';
                }
                break;
            case Status::Annulee:
                $paragraphs[] = sprintf('Votre demande de %s a été annulée le %s.', $what, Dates::dayMonthYear($request->decidedAt ?? $request->updatedAt));
                break;
        }
        if (count($pending) > 1) {
            $paragraphs[] = sprintf('Vous avez %d demandes en attente ; voici la plus récente. Les autres sont listées sur votre tableau de bord.', count($pending));
        }

        return new Reply('statut_demande', 'answer', $paragraphs, $facts, [$this->chip('circuit'), $this->chip('annulation')], $this->link('Ouvrir la demande', '/demandes/' . $request->id));
    }

    private function circuit(User $user): Reply
    {
        try {
            ['chain' => $chain, 'skipped' => $skipped] = $this->router->chainFor($user, LeaveType::Annuel);
            $rights = $this->router->chainFor($user, LeaveType::Maladie)['chain'];
        } catch (ValidationFailed $e) {
            return new Reply('circuit', 'answer', $e->errors, [], [$this->chip('contact_rh')]);
        }
        $facts = [];
        foreach ($chain as $position => $level) {
            $facts[] = [sprintf('%d. %s', $position + 1, $this->capitalize($level->stageLabel())), $this->names($this->router->approversFor($user, $level))];
        }
        $paragraphs = [
            sprintf(
                'Votre demande de congé annuel passe par %s. La dernière validation débite votre solde, et vous êtes notifié à chaque étape.',
                count($chain) === 1 ? 'un seul niveau' : count($chain) . ' niveaux, dans cet ordre',
            ),
        ];
        if ($skipped !== []) {
            $paragraphs[] = sprintf(
                'Le poste de %s est vacant : ce niveau est sauté et la demande passe directement au suivant.',
                implode(' et de ', array_map(static fn (Role $r): string => $r->stageLabel(), $skipped)),
            );
        }
        $paragraphs[] = sprintf(
            'Les congés de droit (maladie, maternité, naissance, événement familial) vont directement au %s%s.',
            $rights[0]->stageLabel(),
            $rights[0] === Role::Rh && $user->role === Role::Employe ? ' ; votre chef de service en est informé' : '',
        );

        return new Reply('circuit', 'answer', $paragraphs, $facts, [$this->chip('statut_demande'), $this->chip('delais')]);
    }

    private function procedure(): Reply
    {
        return new Reply('procedure', 'answer', [
            'Depuis le tableau de bord, ouvrez « Nouvelle demande », choisissez le type de congé puis les dates.',
            "Avant l'envoi, l'aperçu affiche les jours ouvrés décomptés, les jours fériés exclus et votre solde après la demande. Un chevauchement, un solde insuffisant ou une ancienneté trop courte sont signalés tout de suite.",
            'La demande part ensuite au premier valideur. Vous suivez chaque étape sur sa fiche et recevez une notification à chaque décision.',
        ], [], [$this->chip('circuit'), $this->chip('delais'), $this->chip('annulation')], $this->link('Faire une demande', '/tableau-de-bord#nouvelle-demande'));
    }

    private function types(): Reply
    {
        $entitlement = $this->config->array('leave.annual_entitlement');
        $events = $this->config->array('leave.family_events');
        $eventDays = array_map(static fn (mixed $e): int => is_array($e) ? (int) ($e['days'] ?? 0) : 0, $events);
        $rules = [
            LeaveType::Annuel->value => sprintf('%s par an (titulaire), %s (stagiaire), décomptés du solde', $this->days((int) ($entitlement['titulaire'] ?? 0)), (int) ($entitlement['stagiaire'] ?? 0)),
            LeaveType::Recuperation->value => 'jours acquis en permanence ou astreinte, décomptés du compteur de récupération',
            LeaveType::Maladie->value => sprintf('à déclarer sous 48 h, certificat au-delà de %s', $this->days($this->config->int('leave.sick_certificate_after_days', 4))),
            LeaveType::Maternite->value => sprintf('%d semaines', $this->config->int('leave.maternity_weeks', 14)),
            LeaveType::Naissance->value => sprintf('%s dans le mois qui suit la naissance', $this->days($this->config->int('leave.birth_days', 3))),
            LeaveType::EvenementFamilial->value => $eventDays === [] ? 'selon l\'événement' : sprintf('%d à %d jours selon l\'événement', min($eventDays), max($eventDays)),
            LeaveType::Pelerinage->value => 'une fois dans la carrière',
            LeaveType::SansSolde->value => 'non rémunéré, motif obligatoire',
        ];
        $facts = [];
        foreach (LeaveType::cases() as $type) {
            $facts[] = [$type->label(), $rules[$type->value]];
        }

        return new Reply('types', 'answer', [
            sprintf('%d types de congés sont gérés. Seuls le congé annuel et la récupération sont décomptés d\'un solde ; les autres suivent leurs propres règles.', count($facts)),
        ], $facts, [$this->chip('annuel'), $this->chip('maladie'), $this->chip('evenement_familial')]);
    }

    private function annual(User $user, DateTimeImmutable $today): Reply
    {
        $entitlement = $this->config->array('leave.annual_entitlement');
        $months = $this->config->int('leave.seniority_months', 6);
        $paragraphs = [
            sprintf(
                "Les titulaires ont droit à %s par an, les stagiaires à %s. Le droit s'ouvre après %d mois d'ancienneté et les jours non pris restent au solde.",
                $this->days((int) ($entitlement['titulaire'] ?? 0)),
                $this->days((int) ($entitlement['stagiaire'] ?? 0)),
                $months,
            ),
            'Seuls les jours ouvrés sont décomptés : samedis, dimanches et jours fériés ne réduisent pas le solde.',
            sprintf(
                "Prévenez au moins %s à l'avance : en deçà, la demande reste possible mais le délai court est signalé au valideur.",
                $this->days($this->config->int('leave.notice_days', 7)),
            ),
        ];
        $available = $this->balances->of($user->id, 'annuel')['available'];
        $facts = [
            ['Vos droits annuels', $this->days($this->entitlement($user))],
            ['Disponibles aujourd\'hui', $this->days($available)],
        ];
        $eligible = $this->eligibleFrom($user);
        if ($eligible > $today) {
            $facts[] = ['Congé annuel possible à partir du', Dates::dayMonthYear($eligible)];
        }

        return new Reply('annuel', 'answer', $paragraphs, $facts, [$this->chip('calcul_jours'), $this->chip('procedure')], $this->link('Faire une demande', '/tableau-de-bord#nouvelle-demande'), 'Règles internes relevées en 2024 (paramétrables) ; voir aussi Code du travail, art. 231 et 232 (majoration d\'ancienneté).');
    }

    private function sick(): Reply
    {
        return new Reply('maladie', 'answer', [
            sprintf(
                "Un arrêt maladie se déclare au plus tard %d heures après son début. Au-delà de %s d'arrêt, un certificat médical est exigé : cochez « certificat remis » une fois le certificat transmis aux RH.",
                24 * $this->config->int('leave.sick_backdate_days', 2),
                $this->days($this->config->int('leave.sick_certificate_after_days', 4)),
            ),
            "Ce congé ne réduit pas votre solde annuel. La demande va directement aux RH ; votre chef de service en est informé.",
        ], [], [$this->chip('procedure'), $this->chip('contact_rh')], $this->link('Déclarer un arrêt', '/tableau-de-bord#nouvelle-demande'), 'Code du travail, art. 271.');
    }

    private function maternity(): Reply
    {
        $weeks = $this->config->int('leave.maternity_weeks', 14);

        return new Reply('maternite', 'answer', [
            sprintf('Le congé de maternité dure %d semaines, soit %d jours calendaires. Indiquez la date de début : la date de fin est calculée automatiquement.', $weeks, 7 * $weeks),
            'Il ne réduit pas votre solde annuel et la demande est traitée directement par les RH.',
        ], [], [$this->chip('naissance'), $this->chip('contact_rh')], null, 'Code du travail, art. 152.');
    }

    private function birth(): Reply
    {
        return new Reply('naissance', 'answer', [
            sprintf(
                "Pour la naissance d'un enfant, le salarié a droit à %s, à prendre dans les %d jours qui suivent. Indiquez la date de naissance dans la demande.",
                $this->days($this->config->int('leave.birth_days', 3)),
                $this->config->int('leave.birth_window_days', 30),
            ),
            'Ces jours ne réduisent pas votre solde annuel ; la demande va directement aux RH.',
        ], [], [$this->chip('maternite'), $this->chip('evenement_familial')], $this->link('Faire une demande', '/tableau-de-bord#nouvelle-demande'), 'Code du travail, art. 269.');
    }

    private function familyEvents(): Reply
    {
        $facts = [];
        foreach ($this->config->array('leave.family_events') as $event) {
            if (is_array($event)) {
                $facts[] = [(string) ($event['label'] ?? ''), $this->days((int) ($event['days'] ?? 0))];
            }
        }

        return new Reply('evenement_familial', 'answer', [
            "Certains événements familiaux ouvrent droit à des jours d'absence, sans réduire votre solde annuel. Choisissez l'événement dans la demande : la durée maximale s'affiche.",
        ], $facts, [$this->chip('naissance'), $this->chip('procedure')], $this->link('Faire une demande', '/tableau-de-bord#nouvelle-demande'), 'Code du travail, art. 274.');
    }

    private function pilgrimage(User $user): Reply
    {
        $paragraphs = ['Le congé de pèlerinage est accordé une seule fois dans la carrière. Il suit le circuit de validation complet et ne réduit pas votre solde annuel.'];
        $paragraphs[] = $this->leaves->hasApproved($user->id, LeaveType::Pelerinage)
            ? 'Vous en avez déjà bénéficié : une nouvelle demande serait refusée.'
            : "Vous n'en avez pas encore bénéficié.";

        return new Reply('pelerinage', 'answer', $paragraphs, [], [$this->chip('circuit'), $this->chip('delais')]);
    }

    private function recovery(User $user): Reply
    {
        $recovery = $this->balances->of($user->id, 'recuperation');

        return new Reply('recuperation', 'answer', [
            'Les jours de récupération compensent les permanences, astreintes et interventions hors horaires. Les RH les créditent sur votre compteur de récupération ; vous les posez ensuite comme un congé ordinaire.',
        ], [
            ['Compteur de récupération', $this->days($recovery['balance'])],
            ['Réservés par des demandes en attente', $this->days($recovery['engaged'])],
            ['Disponibles', $this->days($recovery['available'])],
        ], [$this->chip('solde'), $this->chip('contact_rh')]);
    }

    private function unpaid(User $user): Reply
    {
        $available = $this->balances->of($user->id, 'annuel')['available'];
        $paragraphs = ["Le congé sans solde n'est pas rémunéré. Indiquez-en le motif : la demande suit le circuit de validation complet."];
        if ($available > 0) {
            $paragraphs[] = sprintf('Il ne touche pas votre solde : vous disposez encore de %s de congé annuel.', $this->days($available));
        }

        return new Reply('sans_solde', 'answer', $paragraphs, [], [$this->chip('solde'), $this->chip('contact_rh')]);
    }

    private function cancellation(User $user, DateTimeImmutable $today): Reply
    {
        $cancellable = array_values(array_filter(
            $this->leaves->forUser($user->id, 30),
            static fn (LeaveRequest $r): bool => $r->isPending() || ($r->status === Status::Approuvee && $r->start > $today),
        ));
        $facts = array_map(
            static fn (LeaveRequest $r): array => [sprintf('%s %s', $r->type->shortLabel(), $r->period()), $r->status->label()],
            array_slice($cancellable, 0, 5),
        );
        $paragraphs = [
            "Une demande en attente s'annule à tout moment depuis sa fiche. Une demande approuvée peut l'être jusqu'à la veille de son début : les jours sont alors recrédités.",
            'Une fois le congé commencé, adressez-vous aux RH.',
        ];
        $paragraphs[] = $cancellable === []
            ? "Aucune de vos demandes n'est annulable en ce moment."
            : sprintf('%s :', count($cancellable) === 1 ? 'Votre demande annulable' : 'Vos demandes annulables');

        return new Reply(
            'annulation',
            'answer',
            $paragraphs,
            $facts,
            [$this->chip('statut_demande'), $this->chip('contact_rh')],
            $cancellable === [] ? null : $this->link('Ouvrir la demande', '/demandes/' . $cancellable[0]->id),
        );
    }

    private function delays(DateTimeImmutable $today): Reply
    {
        $paragraphs = [sprintf(
            "Pour un congé annuel, prévenez au moins %s à l'avance. Un arrêt maladie se déclare sous %d heures et le congé de naissance se prend dans les %d jours qui suivent la naissance.",
            $this->days($this->config->int('leave.notice_days', 7)),
            24 * $this->config->int('leave.sick_backdate_days', 2),
            $this->config->int('leave.birth_window_days', 30),
        )];
        $year = (int) $today->format('Y');
        $delays = $this->stats->delays($year);
        if ($delays === []) {
            $year--;
            $delays = $this->stats->delays($year);
        }
        $facts = [];
        if ($delays !== []) {
            $paragraphs[] = sprintf('Délais de décision constatés en %d, par niveau (médiane) :', $year);
            foreach ($delays as $row) {
                $facts[] = [$this->capitalize($row['label']), $this->days(round($row['median'], 1))];
            }
        }

        return new Reply('delais', 'answer', $paragraphs, $facts, [$this->chip('circuit'), $this->chip('statut_demande')]);
    }

    private function contact(): Reply
    {
        $names = array_map(static fn (User $u): string => $u->fullName(), $this->users->withRole(Role::Rh));
        $facts = [
            ['E-mail', $this->config->string('hr_contact.email')],
            ['Téléphone', $this->config->string('hr_contact.phone')],
            ['Bureau', $this->config->string('hr_contact.office')],
            ['Interlocuteurs', implode(', ', $names)],
        ];

        // Une coordonnée non configurée n'est pas affichée.
        return new Reply('contact_rh', 'answer', [
            'Les RH traitent les questions qui sortent de mon périmètre : paie, situation administrative, cas particuliers.',
        ], array_values(array_filter($facts, static fn (array $fact): bool => $fact[1] !== '')), [$this->chip('types')]);
    }

    private function holidays(string $question, DateTimeImmutable $today): Reply
    {
        $calendar = $this->workingDays->calendar();
        $dates = (new DateExtractor($today))->extract($question);
        $note = 'Les fêtes religieuses suivent le calendrier lunaire : leurs dates restent prévisionnelles tant que les RH ne les ont pas confirmées.';

        if (count($dates) === 1) {
            $day = $dates[0];
            $holiday = $calendar->on($day);
            $paragraphs = [match (true) {
                $holiday !== null => sprintf(
                    'Le %s est férié : %s%s.',
                    Dates::long($day),
                    $holiday->label,
                    $holiday->confirmed ? '' : ', date prévisionnelle',
                ),
                !$this->workingDays->isWorkingWeekday($day) => sprintf("Le %s tombe un week-end : ce n'est pas un jour travaillé.", Dates::long($day)),
                default => sprintf("Le %s n'est pas férié : c'est un jour travaillé.", Dates::long($day)),
            }];
            if (!$calendar->hasReligiousDates((int) $day->format('Y'))) {
                $paragraphs[] = sprintf('Les fêtes religieuses de %s ne sont pas encore saisies.', $day->format('Y'));
            }

            return new Reply('jours_feries', 'answer', $paragraphs, [], [$this->chip('calcul_jours')], $this->link('Voir le calendrier', '/calendrier'));
        }

        $facts = [];
        foreach ($calendar->upcoming($today, 6) as $holiday) {
            $facts[] = [
                $this->capitalize(Dates::long($holiday->date)),
                $holiday->label . ($holiday->confirmed ? '' : ', date prévisionnelle'),
            ];
        }

        return new Reply('jours_feries', 'answer', ['Les prochains jours fériés :', $note], $facts, [$this->chip('calcul_jours')], $this->link('Voir le calendrier', '/calendrier'));
    }

    private function count(User $user, string $question, DateTimeImmutable $today): Reply
    {
        $dates = (new DateExtractor($today))->extract($question);
        $example = $this->exampleRange($today);

        if (count($dates) >= 2) {
            [$start, $end] = [$dates[0], $dates[1]];
            if ($end < $start) {
                [$start, $end] = [$end, $start];
            }
            if (Dates::diffDays($start, $end) > 366) {
                return new Reply('calcul_jours', 'answer', ["Cette période dépasse un an : précisez des dates plus proches."], [], [
                    ['label' => 'Exemple : ' . $example, 'intent' => 'calcul_jours', 'question' => 'Combien de jours ' . $example . ' ?'],
                ]);
            }
            $breakdown = $this->workingDays->breakdown($start, $end);
            $paragraphs = [sprintf(
                '%s : %s %s sur %s.',
                $this->capitalize(Dates::range($start, $end)),
                $this->plural($breakdown['working'], 'jour ouvré', 'jours ouvrés'),
                Dates::agree($breakdown['working'], 'décompté', 'décomptés'),
                $this->plural($breakdown['calendar'], 'jour calendaire', 'jours calendaires'),
            )];
            $facts = [
                ['Week-end', $this->days($breakdown['weekend'])],
                ['Jours fériés en semaine', $breakdown['holidays'] === []
                    ? 'aucun'
                    : implode(', ', array_map(
                        static fn ($h): string => $h->label . ' (' . Dates::dayMonth($h->date) . ($h->confirmed ? '' : ', prévisionnel') . ')',
                        $breakdown['holidays'],
                    ))],
            ];
            $available = $this->balances->of($user->id, 'annuel')['available'];
            $facts[] = ['Solde annuel après ce congé', $available - $breakdown['working'] < 0
                ? sprintf('insuffisant (%s %s)', $this->days($available), Dates::agree($available, 'disponible', 'disponibles'))
                : $this->days($available - $breakdown['working'])];
            foreach (array_unique([(int) $start->format('Y'), (int) $end->format('Y')]) as $year) {
                if (!$this->workingDays->calendar()->hasReligiousDates($year)) {
                    $paragraphs[] = sprintf('Les fêtes religieuses de %d ne sont pas encore saisies : le décompte pourra changer.', $year);
                }
            }

            return new Reply('calcul_jours', 'answer', $paragraphs, $facts, [$this->chip('jours_feries')], $this->link('Faire cette demande', '/tableau-de-bord?debut=' . Dates::iso($start) . '&fin=' . Dates::iso($end) . '#nouvelle-demande'));
        }

        if (count($dates) === 1 && preg_match('~\b(\d{1,3})\s*(?:jours?|j)\b~u', TextNormalizer::fold($question), $m) === 1 && (int) $m[1] > 0 && (int) $m[1] <= 60) {
            $start = $dates[0];
            $end = $this->workingDays->endAfter($start, (int) $m[1]);
            $return = $end->modify('+1 day');
            for ($guard = 0; $guard < 30 && !$this->workingDays->isWorkingDay($return); $guard++) {
                $return = $return->modify('+1 day');
            }

            return new Reply('calcul_jours', 'answer', [sprintf(
                '%s à partir du %s se terminent le %s ; reprise le %s.',
                $this->capitalize($this->plural((int) $m[1], 'jour ouvré', 'jours ouvrés')),
                Dates::long($start),
                Dates::long($end),
                Dates::long($return),
            )], [], [$this->chip('jours_feries')], $this->link('Faire cette demande', '/tableau-de-bord?debut=' . Dates::iso($start) . '&fin=' . Dates::iso($end) . '#nouvelle-demande'));
        }

        return new Reply('calcul_jours', 'answer', [
            'Je compte les jours ouvrés d\'une période en excluant week-ends et jours fériés. Donnez les dates de début et de fin, par exemple « ' . $example . ' ».',
        ], [], [
            ['label' => 'Combien de jours ' . $example . ' ?', 'intent' => 'calcul_jours', 'question' => 'Combien de jours ' . $example . ' ?'],
        ]);
    }

    /**
     * @param list<array<string, mixed>> $history
     * @return list<array{0: string, 1: string}>
     */
    private function steps(LeaveRequest $request, array $history): array
    {
        $current = $request->stageIndex();
        $facts = [];
        foreach ($request->chain as $position => $level) {
            $decision = null;
            foreach ($history as $event) {
                if (in_array($event['action'], ['niveau_valide', 'demande_approuvee'], true) && $event['stage'] === $level->value) {
                    $decision = $event;
                }
            }
            $state = match (true) {
                $decision !== null => 'validé le ' . Dates::short(Dates::fromDb((string) $decision['created_at'])),
                $current === $position => 'en cours',
                default => 'à venir',
            };
            $facts[] = [sprintf('%d. %s', $position + 1, $this->capitalize($level->stageLabel())), $state];
        }

        return $facts;
    }

    /**
     * @param list<array<string, mixed>> $history
     * @return array<string, mixed>|null
     */
    private function lastEvent(array $history, string $action): ?array
    {
        $found = null;
        foreach ($history as $event) {
            if ($event['action'] === $action) {
                $found = $event;
            }
        }

        return $found;
    }

    /** @return array{label: string, intent: string, question?: string} */
    private function chip(string $intent, ?string $question = null): array
    {
        $chip = ['label' => self::LABELS[$intent] ?? $intent, 'intent' => $intent];
        if ($question !== null && $question !== '') {
            $chip['question'] = $question;
        }

        return $chip;
    }

    /** @return list<array{label: string, intent?: string, question?: string}> */
    private function starters(DateTimeImmutable $today): array
    {
        $example = 'Combien de jours ' . $this->exampleRange($today) . ' ?';

        return [
            $this->chip('solde'),
            $this->chip('statut_demande'),
            $this->chip('circuit'),
            ['label' => $example, 'intent' => 'calcul_jours', 'question' => $example],
        ];
    }

    /** Une semaine de travail type, deux semaines plus tard : « du 11 au 15 janvier ». */
    private function exampleRange(DateTimeImmutable $today): string
    {
        $monday = $today->modify('monday next week')->modify('+1 week');
        $friday = $monday->modify('+4 days');
        $day = static fn (DateTimeImmutable $d): string => $d->format('j') === '1' ? '1er' : $d->format('j');
        if ($monday->format('n') === $friday->format('n')) {
            return sprintf('du %s au %s %s', $day($monday), $day($friday), Dates::monthName((int) $friday->format('n')));
        }

        return sprintf(
            'du %s %s au %s %s',
            $day($monday),
            Dates::monthName((int) $monday->format('n')),
            $day($friday),
            Dates::monthName((int) $friday->format('n')),
        );
    }

    /** @param list<User> $users */
    private function names(array $users): string
    {
        if ($users === []) {
            return 'poste vacant';
        }
        $names = array_map(static fn (User $u): string => $u->fullName(), array_slice($users, 0, 3));
        $last = array_pop($names);

        return $names === [] ? $last : implode(', ', $names) . ' ou ' . $last;
    }

    private function entitlement(User $user): float
    {
        return (float) ($this->config->array('leave.annual_entitlement')[$user->contract->value] ?? 0);
    }

    private function eligibleFrom(User $user): DateTimeImmutable
    {
        return $user->hiredOn->modify('+' . $this->config->int('leave.seniority_months', 6) . ' months');
    }

    private function days(float|int $value): string
    {
        return Dates::plural($value, 'jour');
    }

    private function plural(int $value, string $singular, string $plural): string
    {
        return Dates::plural($value, $singular, $plural);
    }

    private function capitalize(string $text): string
    {
        return mb_strtoupper(mb_substr($text, 0, 1)) . mb_substr($text, 1);
    }

    /** @return array{label: string, href: string} */
    private function link(string $label, string $path): array
    {
        return ['label' => $label, 'href' => $this->basePath . $path];
    }
}
