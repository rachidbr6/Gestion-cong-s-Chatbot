<?php

declare(strict_types=1);

namespace Conges\Leave;

use Conges\Domain\LeaveType;
use Conges\Support\Dates;
use DateTimeImmutable;

/** Demande en cours de saisie, avant contrôle des règles. */
final class LeaveDraft
{
    public function __construct(
        public readonly LeaveType $type,
        public readonly DateTimeImmutable $start,
        public readonly ?DateTimeImmutable $end,
        public readonly ?string $subtype = null,
        public readonly ?DateTimeImmutable $eventDate = null,
        public readonly ?string $reason = null,
        public readonly bool $certificate = false,
    ) {
    }

    /**
     * Lecture du formulaire (champs : type, debut, fin, evenement, date_evenement, motif, certificat).
     *
     * @param array<string, mixed> $input
     * @return array{0: self|null, 1: list<string>}
     */
    public static function fromInput(array $input): array
    {
        $errors = [];
        $type = LeaveType::tryFrom(self::text($input, 'type'));
        if ($type === null) {
            $errors[] = 'Choisissez un type de congé.';
        }
        $start = Dates::parse(self::text($input, 'debut'));
        if ($start === null) {
            $errors[] = 'Indiquez une date de début valide.';
        }
        $endText = self::text($input, 'fin');
        $end = Dates::parse($endText);
        if ($end === null && $type !== LeaveType::Maternite) {
            $errors[] = 'Indiquez une date de fin valide.';
        }
        $eventText = self::text($input, 'date_evenement');
        $eventDate = Dates::parse($eventText);
        if ($eventText !== '' && $eventDate === null) {
            $errors[] = "La date de l'événement n'est pas valide.";
        }
        $reason = self::text($input, 'motif');
        if (mb_strlen($reason) > 500) {
            $errors[] = 'Le motif ne doit pas dépasser 500 caractères.';
        }
        if ($errors !== [] || $start === null) {
            return [null, $errors];
        }
        $subtype = self::text($input, 'evenement');

        return [new self(
            $type,
            $start,
            $end,
            $subtype === '' ? null : $subtype,
            $eventDate,
            $reason === '' ? null : $reason,
            in_array($input['certificat'] ?? null, ['1', 'on', 1, true], true),
        ), []];
    }

    /** @param array<string, mixed> $input */
    private static function text(array $input, string $key): string
    {
        $value = $input[$key] ?? '';

        return is_string($value) ? trim($value) : '';
    }
}
