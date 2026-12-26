<?php

declare(strict_types=1);

namespace Conges\Clock;

use DateTimeImmutable;

/** Source de l'heure courante, injectable pour les tests et le jeu de démonstration. */
interface Clock
{
    public function now(): DateTimeImmutable;

    public function today(): DateTimeImmutable;
}
