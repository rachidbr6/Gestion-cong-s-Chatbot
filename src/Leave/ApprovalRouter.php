<?php

declare(strict_types=1);

namespace Conges\Leave;

use Conges\Domain\LeaveRequest;
use Conges\Domain\LeaveType;
use Conges\Domain\Role;
use Conges\Domain\User;
use Conges\Errors\ValidationFailed;
use Conges\Repository\LeaveRepository;
use Conges\Repository\OrgRepository;
use Conges\Repository\UserRepository;

/**
 * Circuit de validation. Congés hiérarchiques : chef de service → chef de
 * département → RH, en partant du niveau au-dessus du demandeur. Congés de
 * droit : RH. Les demandes des RH vont au directeur, celles du directeur aux RH.
 * Un niveau sans titulaire est sauté (et tracé dans le journal).
 */
final class ApprovalRouter
{
    public function __construct(
        private readonly OrgRepository $org,
        private readonly UserRepository $users,
    ) {
    }

    /** @return array{chain: list<Role>, skipped: list<Role>} */
    public function chainFor(User $requester, LeaveType $type): array
    {
        $levels = match (true) {
            $requester->role === Role::Rh => [Role::Directeur],
            $requester->role === Role::Directeur => [Role::Rh],
            !$type->isHierarchical() => [Role::Rh],
            $requester->role === Role::ChefService => [Role::ChefDepartement, Role::Rh],
            $requester->role === Role::ChefDepartement => [Role::Rh],
            default => [Role::ChefService, Role::ChefDepartement, Role::Rh],
        };

        $chain = [];
        $skipped = [];
        foreach ($levels as $level) {
            if ($this->approversFor($requester, $level) === []) {
                $skipped[] = $level;
            } else {
                $chain[] = $level;
            }
        }
        if ($chain === []) {
            foreach ([Role::Rh, Role::Directeur] as $fallback) {
                if ($this->approversFor($requester, $fallback) !== []) {
                    $chain[] = $fallback;
                    break;
                }
            }
        }
        if ($chain === []) {
            throw new ValidationFailed(['Aucun valideur n\'est configuré pour votre poste : contactez les RH.']);
        }

        return ['chain' => $chain, 'skipped' => $skipped];
    }

    /** @return list<User> personnes habilitées à décider à ce niveau pour ce demandeur */
    public function approversFor(User $requester, Role $level): array
    {
        $candidates = match ($level) {
            Role::ChefService => [$this->org->headOfService($requester)],
            Role::ChefDepartement => [$this->org->headOfDepartment($requester)],
            Role::Rh, Role::Directeur => $this->users->withRole($level),
            Role::Employe => [],
        };

        return array_values(array_filter(
            $candidates,
            static fn (?User $u): bool => $u !== null && $u->id !== $requester->id,
        ));
    }

    public function canAct(User $actor, LeaveRequest $request, User $requester): bool
    {
        if (!$request->isPending() || $request->stage === null || $actor->id === $requester->id) {
            return false;
        }
        foreach ($this->approversFor($requester, $request->stage) as $approver) {
            if ($approver->id === $actor->id) {
                return true;
            }
        }

        return false;
    }

    /** @return list<array<string, mixed>> demandes qui attendent la décision de cet utilisateur */
    public function queueFor(User $actor, LeaveRepository $leaves): array
    {
        return match ($actor->role) {
            Role::ChefService => $leaves->queue(Role::ChefService, $this->org->servicesHeadedBy($actor), null, $actor->id),
            Role::ChefDepartement => $leaves->queue(
                Role::ChefDepartement,
                $this->org->servicesInDepartments($this->org->departmentsHeadedBy($actor)),
                null,
                $actor->id,
            ),
            Role::Rh => $leaves->queue(Role::Rh, null, null, $actor->id),
            Role::Directeur => $leaves->queue(Role::Directeur, null, null, $actor->id),
            Role::Employe => [],
        };
    }
}
