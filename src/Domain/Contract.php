<?php

declare(strict_types=1);

namespace Conges\Domain;

enum Contract: string
{
    case Titulaire = 'titulaire';
    case Stagiaire = 'stagiaire';

    public function label(): string
    {
        return match ($this) {
            self::Titulaire => 'Titulaire',
            self::Stagiaire => 'Stagiaire',
        };
    }
}
