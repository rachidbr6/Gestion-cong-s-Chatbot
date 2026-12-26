<?php

declare(strict_types=1);

namespace Conges\Repository;

use Conges\Database\Db;
use Conges\Domain\Department;
use Conges\Domain\Role;
use Conges\Domain\Service;
use Conges\Domain\User;

/** Organigramme : départements, services et leurs responsables. */
final class OrgRepository
{
    /** @var array<int, Service>|null */
    private ?array $services = null;

    /** @var array<int, Department>|null */
    private ?array $departments = null;

    public function __construct(private readonly Db $db, private readonly UserRepository $users)
    {
    }

    /** @return array<int, Department> */
    public function departments(): array
    {
        if ($this->departments === null) {
            $this->departments = [];
            foreach ($this->db->all('SELECT * FROM departments ORDER BY name') as $row) {
                $department = Department::fromRow($row);
                $this->departments[$department->id] = $department;
            }
        }

        return $this->departments;
    }

    /** @return array<int, Service> */
    public function services(): array
    {
        if ($this->services === null) {
            $this->services = [];
            foreach ($this->db->all('SELECT * FROM services ORDER BY name') as $row) {
                $service = Service::fromRow($row);
                $this->services[$service->id] = $service;
            }
        }

        return $this->services;
    }

    public function service(?int $id): ?Service
    {
        return $id === null ? null : ($this->services()[$id] ?? null);
    }

    public function department(?int $id): ?Department
    {
        return $id === null ? null : ($this->departments()[$id] ?? null);
    }

    /** Département d'un agent : celui de son service, ou celui qu'il dirige. */
    public function departmentOf(User $user): ?Department
    {
        $service = $this->service($user->serviceId);
        if ($service !== null) {
            return $this->department($service->departmentId);
        }
        foreach ($this->departments() as $department) {
            if ($department->headId === $user->id) {
                return $department;
            }
        }

        return null;
    }

    public function headOfService(User $user): ?User
    {
        $service = $this->service($user->serviceId);
        if ($service === null || $service->headId === null || $service->headId === $user->id) {
            return null;
        }
        $head = $this->users->find($service->headId);

        return $head !== null && $head->active ? $head : null;
    }

    public function headOfDepartment(User $user): ?User
    {
        $department = $this->departmentOf($user);
        if ($department === null || $department->headId === null || $department->headId === $user->id) {
            return null;
        }
        $head = $this->users->find($department->headId);

        return $head !== null && $head->active ? $head : null;
    }

    /** @return list<int> services dirigés par cet utilisateur (chef de service) */
    public function servicesHeadedBy(User $user): array
    {
        return array_values(array_map(
            static fn (Service $s): int => $s->id,
            array_filter($this->services(), static fn (Service $s): bool => $s->headId === $user->id),
        ));
    }

    /** @return list<int> départements dirigés par cet utilisateur */
    public function departmentsHeadedBy(User $user): array
    {
        return array_values(array_map(
            static fn (Department $d): int => $d->id,
            array_filter($this->departments(), static fn (Department $d): bool => $d->headId === $user->id),
        ));
    }

    /**
     * @param list<int> $departmentIds
     * @return list<int>
     */
    public function servicesInDepartments(array $departmentIds): array
    {
        return array_values(array_map(
            static fn (Service $s): int => $s->id,
            array_filter($this->services(), static fn (Service $s): bool => in_array($s->departmentId, $departmentIds, true)),
        ));
    }

    /**
     * Services dont un utilisateur voit le planning d'équipe.
     *
     * @return list<int>|null null = tous les services
     */
    public function visibleServices(User $user): ?array
    {
        return match ($user->role) {
            Role::Rh, Role::Directeur => null,
            Role::ChefDepartement => $this->servicesInDepartments($this->departmentsHeadedBy($user)),
            Role::ChefService => array_values(array_unique([...$this->servicesHeadedBy($user), ...($user->serviceId !== null ? [$user->serviceId] : [])])),
            Role::Employe => $user->serviceId !== null ? [$user->serviceId] : [],
        };
    }

    public function serviceName(?int $id): string
    {
        return $this->service($id)->name ?? '—';
    }

    public function forget(): void
    {
        $this->services = null;
        $this->departments = null;
    }

    /** @param array<string, mixed> $data */
    public function createDepartment(array $data): int
    {
        $this->forget();

        return $this->db->insert('departments', $data);
    }

    /** @param array<string, mixed> $data */
    public function createService(array $data): int
    {
        $this->forget();

        return $this->db->insert('services', $data);
    }

    public function setServiceHead(int $serviceId, ?int $userId): void
    {
        $this->forget();
        $this->db->update('services', ['head_id' => $userId], 'id = :id', ['id' => $serviceId]);
    }

    public function setDepartmentHead(int $departmentId, ?int $userId): void
    {
        $this->forget();
        $this->db->update('departments', ['head_id' => $userId], 'id = :id', ['id' => $departmentId]);
    }
}
