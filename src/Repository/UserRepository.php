<?php

declare(strict_types=1);

namespace Conges\Repository;

use Conges\Database\Db;
use Conges\Domain\Role;
use Conges\Domain\User;

final class UserRepository
{
    public function __construct(private readonly Db $db)
    {
    }

    public function find(int $id): ?User
    {
        $row = $this->db->one('SELECT * FROM users WHERE id = ?', [$id]);

        return $row === null ? null : User::fromRow($row);
    }

    /** @return array{user: User, hash: string}|null */
    public function credentials(string $email): ?array
    {
        $row = $this->db->one('SELECT * FROM users WHERE email = ? AND active = 1', [self::normalizeEmail($email)]);

        return $row === null ? null : ['user' => User::fromRow($row), 'hash' => (string) $row['password_hash']];
    }

    public function emailExists(string $email, ?int $exceptId = null): bool
    {
        return $this->db->value(
            'SELECT COUNT(*) FROM users WHERE email = ? AND id <> ?',
            [self::normalizeEmail($email), $exceptId ?? 0],
        ) > 0;
    }

    /** @return list<User> */
    public function all(bool $activeOnly = true): array
    {
        $rows = $this->db->all(
            'SELECT * FROM users' . ($activeOnly ? ' WHERE active = 1' : '') . ' ORDER BY last_name, first_name',
        );

        return array_map(User::fromRow(...), $rows);
    }

    /**
     * @param list<int> $serviceIds
     * @return list<User>
     */
    public function inServices(array $serviceIds): array
    {
        if ($serviceIds === []) {
            return [];
        }
        $marks = implode(', ', array_fill(0, count($serviceIds), '?'));
        $rows = $this->db->all(
            "SELECT * FROM users WHERE active = 1 AND service_id IN ($marks) ORDER BY last_name, first_name",
            $serviceIds,
        );

        return array_map(User::fromRow(...), $rows);
    }

    /** @return list<User> */
    public function withRole(Role $role): array
    {
        $rows = $this->db->all('SELECT * FROM users WHERE active = 1 AND role = ? ORDER BY id', [$role->value]);

        return array_map(User::fromRow(...), $rows);
    }

    /** @param array<string, mixed> $data */
    public function create(array $data): int
    {
        $data['email'] = self::normalizeEmail((string) $data['email']);

        return $this->db->insert('users', $data);
    }

    /** @param array<string, mixed> $data */
    public function update(int $id, array $data): void
    {
        if (isset($data['email'])) {
            $data['email'] = self::normalizeEmail((string) $data['email']);
        }
        $this->db->update('users', $data, 'id = :id', ['id' => $id]);
    }

    public static function normalizeEmail(string $email): string
    {
        return mb_strtolower(trim($email));
    }
}
