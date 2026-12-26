<?php

declare(strict_types=1);

namespace Conges\Domain;

use Conges\Support\Dates;
use DateTimeImmutable;

final class User
{
    public function __construct(
        public readonly int $id,
        public readonly string $email,
        public readonly string $firstName,
        public readonly string $lastName,
        public readonly Role $role,
        public readonly Contract $contract,
        public readonly ?int $serviceId,
        public readonly DateTimeImmutable $hiredOn,
        public readonly bool $active = true,
    ) {
    }

    /** @param array<string, mixed> $row */
    public static function fromRow(array $row): self
    {
        return new self(
            (int) $row['id'],
            (string) $row['email'],
            (string) $row['first_name'],
            (string) $row['last_name'],
            Role::from((string) $row['role']),
            Contract::from((string) $row['contract']),
            $row['service_id'] === null ? null : (int) $row['service_id'],
            Dates::fromDb((string) $row['hired_on'])->setTime(0, 0),
            (bool) $row['active'],
        );
    }

    public function fullName(): string
    {
        return $this->firstName . ' ' . $this->lastName;
    }

    public function initials(): string
    {
        return mb_strtoupper(mb_substr($this->firstName, 0, 1) . mb_substr($this->lastName, 0, 1));
    }
}
