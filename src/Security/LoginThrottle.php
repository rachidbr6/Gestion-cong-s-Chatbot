<?php

declare(strict_types=1);

namespace Conges\Security;

use Conges\Database\Db;
use Conges\Support\Dates;
use DateTimeImmutable;

/** Limite les essais de mot de passe : au-delà de N échecs en M minutes, la connexion est suspendue. */
final class LoginThrottle
{
    public function __construct(
        private readonly Db $db,
        private readonly int $maxAttempts,
        private readonly int $windowMinutes,
    ) {
    }

    public function blocked(string $email, string $ip, DateTimeImmutable $now): bool
    {
        $since = Dates::stamp($now->modify('-' . $this->windowMinutes . ' minutes'));
        $byEmail = (int) $this->db->value(
            'SELECT COUNT(*) FROM login_attempts WHERE email = ? AND attempted_at >= ?',
            [$email, $since],
        );
        $byIp = (int) $this->db->value(
            'SELECT COUNT(*) FROM login_attempts WHERE ip = ? AND attempted_at >= ?',
            [$ip, $since],
        );

        return $byEmail >= $this->maxAttempts || $byIp >= $this->maxAttempts * 4;
    }

    public function failed(string $email, string $ip, DateTimeImmutable $now): void
    {
        $this->db->insert('login_attempts', ['email' => $email, 'ip' => $ip, 'attempted_at' => Dates::stamp($now)]);
    }

    public function clear(string $email): void
    {
        $this->db->run('DELETE FROM login_attempts WHERE email = ?', [$email]);
    }

    public function windowMinutes(): int
    {
        return $this->windowMinutes;
    }
}
