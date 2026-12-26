<?php

declare(strict_types=1);

namespace Conges\Domain;

use Conges\Support\Dates;
use DateTimeImmutable;

final class LeaveRequest
{
    /** @param list<Role> $chain niveaux de validation figés au dépôt */
    public function __construct(
        public readonly int $id,
        public readonly int $userId,
        public readonly LeaveType $type,
        public readonly ?string $subtype,
        public readonly DateTimeImmutable $start,
        public readonly DateTimeImmutable $end,
        public readonly ?DateTimeImmutable $eventDate,
        public readonly int $days,
        public readonly ?string $reason,
        public readonly bool $certificate,
        public readonly Status $status,
        public readonly ?Role $stage,
        public readonly array $chain,
        public readonly DateTimeImmutable $createdAt,
        public readonly DateTimeImmutable $updatedAt,
        public readonly ?DateTimeImmutable $decidedAt,
    ) {
    }

    /** @param array<string, mixed> $row */
    public static function fromRow(array $row): self
    {
        $chain = array_values(array_map(
            static fn (string $s): Role => Role::from($s),
            array_filter(explode(',', (string) $row['chain'])),
        ));

        return new self(
            (int) $row['id'],
            (int) $row['user_id'],
            LeaveType::from((string) $row['type']),
            $row['subtype'] === null ? null : (string) $row['subtype'],
            Dates::fromDb((string) $row['start_date'])->setTime(0, 0),
            Dates::fromDb((string) $row['end_date'])->setTime(0, 0),
            $row['event_date'] === null ? null : Dates::fromDb((string) $row['event_date'])->setTime(0, 0),
            (int) $row['days'],
            $row['reason'] === null ? null : (string) $row['reason'],
            (bool) $row['certificate'],
            Status::from((string) $row['status']),
            $row['stage'] === null ? null : Role::from((string) $row['stage']),
            $chain,
            Dates::fromDb((string) $row['created_at']),
            Dates::fromDb((string) $row['updated_at']),
            $row['decided_at'] === null ? null : Dates::fromDb((string) $row['decided_at']),
        );
    }

    public function isPending(): bool
    {
        return $this->status === Status::EnAttente;
    }

    /** Position (0, 1, 2…) du niveau courant dans le circuit, ou null si la demande est close. */
    public function stageIndex(): ?int
    {
        if ($this->stage === null) {
            return null;
        }
        $index = array_search($this->stage, $this->chain, true);

        return $index === false ? null : (int) $index;
    }

    public function nextStage(): ?Role
    {
        $index = $this->stageIndex();
        if ($index === null) {
            return null;
        }

        return $this->chain[$index + 1] ?? null;
    }

    public function period(): string
    {
        return Dates::range($this->start, $this->end);
    }
}
