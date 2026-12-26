<?php

declare(strict_types=1);

namespace Conges\Domain;

final class Service
{
    public function __construct(
        public readonly int $id,
        public readonly int $departmentId,
        public readonly string $name,
        public readonly ?int $headId,
    ) {
    }

    /** @param array<string, mixed> $row */
    public static function fromRow(array $row): self
    {
        return new self(
            (int) $row['id'],
            (int) $row['department_id'],
            (string) $row['name'],
            $row['head_id'] === null ? null : (int) $row['head_id'],
        );
    }
}
