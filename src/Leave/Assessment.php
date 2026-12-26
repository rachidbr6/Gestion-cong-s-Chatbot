<?php

declare(strict_types=1);

namespace Conges\Leave;

use Conges\Calendar\Holiday;
use Conges\Support\Dates;
use DateTimeImmutable;

/** Résultat du contrôle d'une demande : décompte, erreurs bloquantes, avertissements. */
final class Assessment
{
    /**
     * @param list<Holiday> $holidays jours fériés exclus du décompte
     * @param list<string> $errors
     * @param list<string> $warnings
     */
    public function __construct(
        public readonly LeaveDraft $draft,
        public readonly DateTimeImmutable $start,
        public readonly DateTimeImmutable $end,
        public readonly int $days,
        public readonly int $calendarDays,
        public readonly array $holidays,
        public readonly array $errors,
        public readonly array $warnings,
        public readonly ?float $balance = null,
        public readonly ?float $engaged = null,
    ) {
    }

    public function ok(): bool
    {
        return $this->errors === [];
    }

    public function available(): ?float
    {
        return $this->balance === null ? null : $this->balance - (float) $this->engaged;
    }

    public function after(): ?float
    {
        $available = $this->available();

        return $available === null ? null : $available - $this->days;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'ok' => $this->ok(),
            'start' => Dates::iso($this->start),
            'end' => Dates::iso($this->end),
            'period' => Dates::range($this->start, $this->end),
            'days' => $this->days,
            'calendarBased' => $this->draft->type->countsCalendarDays(),
            'unit' => $this->draft->type->countsCalendarDays()
                ? Dates::agree($this->days, 'jour calendaire', 'jours calendaires')
                : Dates::agree($this->days, 'jour ouvré', 'jours ouvrés'),
            'calendarDays' => $this->calendarDays,
            'holidays' => array_map(static fn (Holiday $h): array => [
                'date' => Dates::dayMonth($h->date),
                'label' => $h->label,
                'confirmed' => $h->confirmed,
            ], $this->holidays),
            'balance' => $this->balance,
            'engaged' => $this->engaged,
            'available' => $this->available(),
            'after' => $this->after(),
            'errors' => $this->errors,
            'warnings' => $this->warnings,
        ];
    }
}
