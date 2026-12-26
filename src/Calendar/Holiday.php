<?php

declare(strict_types=1);

namespace Conges\Calendar;

use DateTimeImmutable;

final class Holiday
{
    public function __construct(
        public readonly DateTimeImmutable $date,
        public readonly string $label,
        /** civil (date fixe) ou religieux/exceptionnel (saisi par les RH) */
        public readonly string $kind,
        /** false : date religieuse prévisionnelle, à confirmer après observation du croissant lunaire */
        public readonly bool $confirmed = true,
    ) {
    }

    public function key(): string
    {
        return $this->date->format('Y-m-d');
    }
}
