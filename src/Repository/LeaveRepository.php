<?php

declare(strict_types=1);

namespace Conges\Repository;

use Conges\Database\Db;
use Conges\Domain\LeaveRequest;
use Conges\Domain\LeaveType;
use Conges\Domain\Role;
use Conges\Domain\Status;
use Conges\Support\Dates;
use DateTimeImmutable;

final class LeaveRepository
{
    public function __construct(private readonly Db $db)
    {
    }

    /** @param array<string, mixed> $row */
    public function insert(array $row): int
    {
        return $this->db->insert('leave_requests', $row);
    }

    public function find(int $id): ?LeaveRequest
    {
        $row = $this->db->one('SELECT * FROM leave_requests WHERE id = ?', [$id]);

        return $row === null ? null : LeaveRequest::fromRow($row);
    }

    /** @return list<LeaveRequest> demandes d'un agent, les plus récentes d'abord */
    public function forUser(int $userId, ?int $limit = null): array
    {
        $sql = 'SELECT * FROM leave_requests WHERE user_id = ? ORDER BY start_date DESC, id DESC';
        if ($limit !== null) {
            $sql .= ' LIMIT ' . max(1, $limit);
        }

        return array_map(LeaveRequest::fromRow(...), $this->db->all($sql, [$userId]));
    }

    /** @return list<LeaveRequest> demandes en attente ou approuvées qui recoupent la période */
    public function overlapping(int $userId, DateTimeImmutable $start, DateTimeImmutable $end, ?int $exceptId = null): array
    {
        $rows = $this->db->all(
            'SELECT * FROM leave_requests
             WHERE user_id = ? AND status IN (?, ?) AND start_date <= ? AND end_date >= ? AND id <> ?
             ORDER BY start_date',
            [$userId, ...Status::blocking(), Dates::iso($end), Dates::iso($start), $exceptId ?? 0],
        );

        return array_map(LeaveRequest::fromRow(...), $rows);
    }

    /** Jours déjà engagés dans des demandes en attente qui débitent ce compteur. */
    public function pendingDays(int $userId, string $kind): int
    {
        $types = array_values(array_map(
            static fn (LeaveType $t): string => $t->value,
            array_filter(LeaveType::cases(), static fn (LeaveType $t): bool => $t->debits() === $kind),
        ));
        if ($types === []) {
            return 0;
        }
        $marks = implode(', ', array_fill(0, count($types), '?'));

        return (int) $this->db->value(
            "SELECT COALESCE(SUM(days), 0) FROM leave_requests WHERE user_id = ? AND status = ? AND type IN ($marks)",
            [$userId, Status::EnAttente->value, ...$types],
        );
    }

    public function hasApproved(int $userId, LeaveType $type, ?int $exceptId = null): bool
    {
        return (int) $this->db->value(
            'SELECT COUNT(*) FROM leave_requests WHERE user_id = ? AND type = ? AND status IN (?, ?) AND id <> ?',
            [$userId, $type->value, ...Status::blocking(), $exceptId ?? 0],
        ) > 0;
    }

    /**
     * Passage d'état atomique : la mise à jour n'a lieu que si la demande est
     * toujours au niveau attendu (évite une double validation concurrente).
     */
    public function transition(
        int $id,
        ?Role $expectedStage,
        Status $status,
        ?Role $stage,
        DateTimeImmutable $at,
        bool $final,
    ): bool {
        $row = [
            'status' => $status->value,
            'stage' => $stage?->value,
            'updated_at' => Dates::stamp($at),
        ];
        if ($final) {
            $row['decided_at'] = Dates::stamp($at);
        }
        $where = 'id = :id AND status = :expected_status AND ' . ($expectedStage === null ? 'stage IS NULL' : 'stage = :expected_stage');
        $params = ['id' => $id, 'expected_status' => Status::EnAttente->value];
        if ($expectedStage !== null) {
            $params['expected_stage'] = $expectedStage->value;
        }

        return $this->db->update('leave_requests', $row, $where, $params) === 1;
    }

    /** Annulation d'une demande approuvée (avant son début). */
    public function cancelApproved(int $id, DateTimeImmutable $at): bool
    {
        return $this->db->update(
            'leave_requests',
            ['status' => Status::Annulee->value, 'stage' => null, 'updated_at' => Dates::stamp($at)],
            'id = :id AND status = :status',
            ['id' => $id, 'status' => Status::Approuvee->value],
        ) === 1;
    }

    /**
     * Demandes en attente à un niveau donné, avec l'agent et son service.
     *
     * @param list<int>|null $serviceIds null = tous les services
     * @param list<int>|null $userIds    restreint aux demandeurs listés
     * @return list<array<string, mixed>>
     */
    public function queue(Role $stage, ?array $serviceIds, ?array $userIds = null, ?int $excludeUserId = null): array
    {
        $sql = 'SELECT r.*, u.first_name, u.last_name, u.role AS user_role, u.service_id
                FROM leave_requests r JOIN users u ON u.id = r.user_id
                WHERE r.status = ? AND r.stage = ?';
        $params = [Status::EnAttente->value, $stage->value];
        $scope = [];
        if ($serviceIds !== null) {
            $scope[] = $serviceIds === [] ? '1 = 0' : 'u.service_id IN (' . implode(', ', array_fill(0, count($serviceIds), '?')) . ')';
            array_push($params, ...$serviceIds);
        }
        if ($userIds !== null && $userIds !== []) {
            $scope[] = 'u.id IN (' . implode(', ', array_fill(0, count($userIds), '?')) . ')';
            array_push($params, ...$userIds);
        }
        if ($scope !== []) {
            $sql .= ' AND (' . implode(' OR ', $scope) . ')';
        }
        if ($excludeUserId !== null) {
            $sql .= ' AND u.id <> ?';
            $params[] = $excludeUserId;
        }

        return $this->db->all($sql . ' ORDER BY r.start_date, r.id', $params);
    }

    /**
     * Absences (en attente ou approuvées) qui recoupent une période, avec l'agent.
     *
     * @param list<int>|null $serviceIds null = tous les services
     * @return list<array<string, mixed>>
     */
    public function absences(DateTimeImmutable $from, DateTimeImmutable $to, ?array $serviceIds, bool $includePending = true): array
    {
        $statuses = $includePending ? Status::blocking() : [Status::Approuvee->value];
        $sql = 'SELECT r.*, u.first_name, u.last_name, u.service_id
                FROM leave_requests r JOIN users u ON u.id = r.user_id
                WHERE r.status IN (' . implode(', ', array_fill(0, count($statuses), '?')) . ')
                  AND r.start_date <= ? AND r.end_date >= ? AND u.active = 1';
        $params = [...$statuses, Dates::iso($to), Dates::iso($from)];
        if ($serviceIds !== null) {
            if ($serviceIds === []) {
                return [];
            }
            $sql .= ' AND u.service_id IN (' . implode(', ', array_fill(0, count($serviceIds), '?')) . ')';
            array_push($params, ...$serviceIds);
        }

        return $this->db->all($sql . ' ORDER BY u.last_name, r.start_date', $params);
    }

    /** @return list<array<string, mixed>> toutes les demandes d'une année (statistiques) */
    public function forYear(int $year): array
    {
        return $this->db->all(
            'SELECT r.*, u.service_id FROM leave_requests r JOIN users u ON u.id = r.user_id
             WHERE r.start_date <= ? AND r.end_date >= ? ORDER BY r.start_date',
            [$year . '-12-31', $year . '-01-01'],
        );
    }

    public function countByStatus(Status $status): int
    {
        return (int) $this->db->value('SELECT COUNT(*) FROM leave_requests WHERE status = ?', [$status->value]);
    }
}
