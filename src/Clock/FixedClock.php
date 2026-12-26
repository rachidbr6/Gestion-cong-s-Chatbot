<?php

declare(strict_types=1);

namespace Conges\Clock;

use DateTimeImmutable;
use DateTimeZone;

/** Horloge arrêtée, déplaçable à la main (tests, rejeu de l'historique de démonstration). */
final class FixedClock implements Clock
{
    private DateTimeImmutable $now;

    public function __construct(DateTimeImmutable|string $now, ?DateTimeZone $timezone = null)
    {
        $this->now = is_string($now)
            ? new DateTimeImmutable($now, $timezone ?? new DateTimeZone('Africa/Casablanca'))
            : $now;
    }

    public function now(): DateTimeImmutable
    {
        return $this->now;
    }

    public function today(): DateTimeImmutable
    {
        return $this->now->setTime(0, 0);
    }

    public function set(DateTimeImmutable $now): void
    {
        $this->now = $now;
    }

    public function advance(string $modifier): void
    {
        $this->now = $this->now->modify($modifier);
    }
}
