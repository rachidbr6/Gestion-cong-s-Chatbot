<?php

declare(strict_types=1);

namespace Conges\Domain;

enum Status: string
{
    case EnAttente = 'en_attente';
    case Approuvee = 'approuvee';
    case Rejetee = 'rejetee';
    case Annulee = 'annulee';

    public function label(): string
    {
        return match ($this) {
            self::EnAttente => 'En attente',
            self::Approuvee => 'Approuvée',
            self::Rejetee => 'Rejetée',
            self::Annulee => 'Annulée',
        };
    }

    /** Une demande en attente ou approuvée occupe sa période (contrôle de chevauchement). */
    public function blocksPeriod(): bool
    {
        return $this === self::EnAttente || $this === self::Approuvee;
    }

    /** @return list<string> */
    public static function blocking(): array
    {
        return [self::EnAttente->value, self::Approuvee->value];
    }
}
