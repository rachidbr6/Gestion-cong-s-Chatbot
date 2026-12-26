<?php

declare(strict_types=1);

namespace Conges\Hr;

use Conges\Clock\Clock;
use Conges\Config;
use Conges\Database\Db;
use Conges\Domain\Contract;
use Conges\Domain\Role;
use Conges\Domain\User;
use Conges\Errors\HttpError;
use Conges\Errors\ValidationFailed;
use Conges\Repository\AuditLog;
use Conges\Repository\HolidayRepository;
use Conges\Repository\LedgerRepository;
use Conges\Repository\OrgRepository;
use Conges\Repository\UserRepository;
use Conges\Support\Dates;

/** Actions réservées aux RH : personnel, droits annuels, ajustements de solde, jours fériés. */
final class HrService
{
    public function __construct(
        private readonly Db $db,
        private readonly Clock $clock,
        private readonly Config $config,
        private readonly UserRepository $users,
        private readonly OrgRepository $org,
        private readonly LedgerRepository $ledger,
        private readonly HolidayRepository $holidays,
        private readonly AuditLog $audit,
    ) {
    }

    /** @param array<string, mixed> $input */
    public function createUser(User $actor, array $input): int
    {
        $this->requireRh($actor);
        $data = $this->validateUser($input, null);
        $password = is_string($input['mot_de_passe'] ?? null) ? $input['mot_de_passe'] : '';
        $min = $this->config->int('security.password_min_length', 10);
        if (mb_strlen($password) < $min) {
            throw new ValidationFailed([sprintf('Le mot de passe provisoire doit contenir au moins %d caractères.', $min)]);
        }

        return $this->db->transaction(function () use ($actor, $data, $password, $input): int {
            $now = $this->clock->now();
            $id = $this->users->create($data + [
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                'active' => 1,
                'created_at' => Dates::stamp($now),
            ]);
            $this->assignHead($id, $data, $input);
            $user = $this->users->find($id) ?? throw HttpError::notFound();
            $days = $this->proratedEntitlement($user);
            if ($days > 0) {
                $this->ledger->add($id, 'annuel', $days, 'Droits ' . $now->format('Y') . ' (prorata à l\'embauche)', $now, null, $actor->id);
            }
            $this->audit->record('agent_cree', $now, $actor->id, null, $id, null, null, [
                'role' => $data['role'],
                'contrat' => $data['contract'],
                'droits' => $days,
            ]);

            return $id;
        });
    }

    /** @param array<string, mixed> $input */
    public function updateUser(User $actor, int $id, array $input): void
    {
        $this->requireRh($actor);
        $before = $this->users->find($id) ?? throw HttpError::notFound('Agent introuvable.');
        $data = $this->validateUser($input, $id);
        $data['active'] = in_array($input['actif'] ?? null, ['1', 'on', 1, true], true) ? 1 : 0;
        if ($before->id === $actor->id && $data['active'] === 0) {
            throw new ValidationFailed(['Vous ne pouvez pas désactiver votre propre compte.']);
        }
        $this->db->transaction(function () use ($actor, $id, $data, $input, $before): void {
            $this->users->update($id, $data);
            $this->assignHead($id, $data, $input);
            $changes = [];
            foreach (['role' => $before->role->value, 'contract' => $before->contract->value, 'service_id' => $before->serviceId, 'active' => (int) $before->active] as $key => $old) {
                if ((string) ($data[$key] ?? '') !== (string) $old) {
                    $changes[$key] = ['avant' => $old, 'après' => $data[$key] ?? null];
                }
            }
            $this->audit->record('agent_modifie', $this->clock->now(), $actor->id, null, $id, null, null, $changes);
        });
    }

    public function adjustBalance(User $actor, int $userId, string $kind, float $days, string $label): void
    {
        $this->requireRh($actor);
        if (!in_array($kind, ['annuel', 'recuperation'], true)) {
            throw new ValidationFailed(['Compteur inconnu.']);
        }
        if ($days === 0.0 || abs($days) > 60 || fmod(abs($days) * 2, 1.0) !== 0.0) {
            throw new ValidationFailed(['Indiquez un nombre de jours non nul, par demi-journée, inférieur à 60.']);
        }
        $label = trim($label);
        if (mb_strlen($label) < 3) {
            throw new ValidationFailed(["Indiquez le motif de l'ajustement (il apparaît sur le relevé de l'agent)."]);
        }
        $user = $this->users->find($userId) ?? throw HttpError::notFound('Agent introuvable.');
        $this->db->transaction(function () use ($actor, $user, $kind, $days, $label): void {
            $now = $this->clock->now();
            $this->ledger->add($user->id, $kind, $days, mb_substr($label, 0, 160), $now, null, $actor->id);
            $this->audit->record('solde_ajuste', $now, $actor->id, null, $user->id, null, $label, ['compteur' => $kind, 'jours' => $days]);
        });
    }

    /** Crédite les droits annuels de l'année à chaque agent actif (une seule fois par agent). */
    public function openYear(User $actor, int $year): int
    {
        $this->requireRh($actor);
        $label = 'Droits ' . $year;

        return $this->db->transaction(function () use ($actor, $year, $label): int {
            $now = $this->clock->now();
            $credited = 0;
            foreach ($this->users->all() as $user) {
                if ($this->ledger->hasEntry($user->id, 'annuel', $label)) {
                    continue;
                }
                $this->ledger->add($user->id, 'annuel', $this->entitlement($user), $label, $now, null, $actor->id);
                $credited++;
            }
            $this->audit->record('annee_ouverte', $now, $actor->id, null, null, null, null, ['annee' => $year, 'agents' => $credited]);

            return $credited;
        });
    }

    public function saveHoliday(User $actor, string $date, string $label, bool $confirmed): void
    {
        $this->requireRh($actor);
        $day = Dates::parse($date) ?? throw new ValidationFailed(['Date invalide.']);
        $label = trim($label);
        if (mb_strlen($label) < 3 || mb_strlen($label) > 120) {
            throw new ValidationFailed(['Indiquez le nom du jour férié (3 à 120 caractères).']);
        }
        $this->holidays->save($day, $label, $confirmed);
        $this->audit->record('jour_ferie_ajoute', $this->clock->now(), $actor->id, null, null, null, $label, [
            'date' => Dates::iso($day),
            'confirme' => $confirmed,
        ]);
    }

    public function confirmHoliday(User $actor, string $date): void
    {
        $this->requireRh($actor);
        $day = Dates::parse($date) ?? throw new ValidationFailed(['Date invalide.']);
        if ($this->holidays->confirm($day)) {
            $this->audit->record('jour_ferie_confirme', $this->clock->now(), $actor->id, null, null, null, null, ['date' => Dates::iso($day)]);
        }
    }

    public function deleteHoliday(User $actor, string $date): void
    {
        $this->requireRh($actor);
        $day = Dates::parse($date) ?? throw new ValidationFailed(['Date invalide.']);
        if ($this->holidays->delete($day)) {
            $this->audit->record('jour_ferie_supprime', $this->clock->now(), $actor->id, null, null, null, null, ['date' => Dates::iso($day)]);
        }
    }

    public function entitlement(User $user): float
    {
        $table = $this->config->array('leave.annual_entitlement');

        return (float) ($table[$user->contract->value] ?? 0);
    }

    /** Droits de l'année au prorata des mois restants (mois d'embauche inclus), par demi-journée. */
    public function proratedEntitlement(User $user): float
    {
        $now = $this->clock->now();
        $months = 13 - (int) $now->format('n');

        return round($this->entitlement($user) * $months / 12 * 2) / 2;
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private function validateUser(array $input, ?int $id): array
    {
        $text = static fn (string $key): string => is_string($input[$key] ?? null) ? trim($input[$key]) : '';
        $errors = [];
        $first = $text('prenom');
        $last = $text('nom');
        $email = UserRepository::normalizeEmail($text('email'));
        if (mb_strlen($first) < 2 || mb_strlen($last) < 2) {
            $errors[] = 'Indiquez le prénom et le nom.';
        }
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $errors[] = "L'adresse e-mail n'est pas valide.";
        } elseif ($this->users->emailExists($email, $id)) {
            $errors[] = 'Cette adresse e-mail est déjà utilisée.';
        }
        $role = Role::tryFrom($text('role'));
        if ($role === null) {
            $errors[] = 'Choisissez un rôle.';
        }
        $contract = Contract::tryFrom($text('contrat'));
        if ($contract === null) {
            $errors[] = 'Choisissez un type de contrat.';
        }
        $serviceId = $text('service') === '' ? null : (int) $text('service');
        if ($serviceId !== null && $this->org->service($serviceId) === null) {
            $errors[] = 'Service inconnu.';
        }
        if (in_array($role, [Role::Employe, Role::ChefService, Role::Rh], true) && $serviceId === null) {
            $errors[] = 'Choisissez le service de rattachement.';
        }
        if ($role === Role::ChefDepartement && $this->org->department((int) $text('departement')) === null) {
            $errors[] = 'Choisissez le département dirigé.';
        }
        $hired = Dates::parse($text('embauche'));
        if ($hired === null) {
            $errors[] = "Indiquez la date d'embauche.";
        }
        if ($errors !== [] || $role === null || $contract === null) {
            throw new ValidationFailed($errors);
        }

        return [
            'first_name' => $first,
            'last_name' => $last,
            'email' => $email,
            'role' => $role->value,
            'contract' => $contract->value,
            'service_id' => $role === Role::ChefDepartement || $role === Role::Directeur ? null : $serviceId,
            'hired_on' => Dates::iso($hired),
        ];
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, mixed> $input
     */
    private function assignHead(int $userId, array $data, array $input): void
    {
        $service = $data['role'] === Role::ChefService->value && $data['service_id'] !== null ? (int) $data['service_id'] : null;
        $department = $data['role'] === Role::ChefDepartement->value && is_numeric($input['departement'] ?? null) ? (int) $input['departement'] : null;
        // Un agent qui change de poste libère la direction qu'il occupait.
        foreach ($this->org->services() as $s) {
            if ($s->headId === $userId && $s->id !== $service) {
                $this->org->setServiceHead($s->id, null);
            }
        }
        foreach ($this->org->departments() as $d) {
            if ($d->headId === $userId && $d->id !== $department) {
                $this->org->setDepartmentHead($d->id, null);
            }
        }
        if ($service !== null) {
            $this->org->setServiceHead($service, $userId);
        }
        if ($department !== null && $department > 0) {
            $this->org->setDepartmentHead($department, $userId);
        }
    }

    private function requireRh(User $actor): void
    {
        if ($actor->role !== Role::Rh) {
            throw HttpError::forbidden('Action réservée aux ressources humaines.');
        }
    }
}
