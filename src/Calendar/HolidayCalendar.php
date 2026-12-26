<?php

declare(strict_types=1);

namespace Conges\Calendar;

use Conges\Support\Dates;
use DateTimeImmutable;

/**
 * Jours fériés marocains : fêtes civiles à date fixe (configuration) et fêtes
 * religieuses ou exceptionnelles datées (table holidays, saisies par les RH,
 * éventuellement prévisionnelles).
 */
final class HolidayCalendar
{
    /** @var array<string, Holiday> */
    private array $dated = [];

    /** @var array<int, array<string, Holiday>> */
    private array $years = [];

    /**
     * @param array<string, array{label: string, since?: int}> $fixed "MM-JJ" => définition
     * @param iterable<Holiday> $dated
     */
    public function __construct(private readonly array $fixed, iterable $dated = [])
    {
        foreach ($dated as $holiday) {
            $this->dated[$holiday->key()] = $holiday;
        }
    }

    public function on(DateTimeImmutable $day): ?Holiday
    {
        return $this->forYear((int) $day->format('Y'))[$day->format('Y-m-d')] ?? null;
    }

    /** @return array<string, Holiday> jours fériés de l'année, triés par date */
    public function forYear(int $year): array
    {
        if (isset($this->years[$year])) {
            return $this->years[$year];
        }
        $list = [];
        foreach ($this->fixed as $monthDay => $definition) {
            if (isset($definition['since']) && $year < $definition['since']) {
                continue;
            }
            $date = DateTimeImmutable::createFromFormat('!Y-m-d', $year . '-' . $monthDay, Dates::timezone());
            if ($date === false) {
                continue;
            }
            $list[$date->format('Y-m-d')] = new Holiday($date, $definition['label'], 'civil');
        }
        foreach ($this->dated as $key => $holiday) {
            if (!str_starts_with($key, $year . '-')) {
                continue;
            }
            $list[$key] = isset($list[$key])
                ? new Holiday($holiday->date, $list[$key]->label . ' + ' . $holiday->label, 'religieux', $holiday->confirmed)
                : $holiday;
        }
        ksort($list);

        return $this->years[$year] = $list;
    }

    /** @return list<Holiday> jours fériés compris entre deux dates incluses */
    public function between(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $found = [];
        for ($year = (int) $from->format('Y'); $year <= (int) $to->format('Y'); $year++) {
            foreach ($this->forYear($year) as $key => $holiday) {
                if ($key >= $from->format('Y-m-d') && $key <= $to->format('Y-m-d')) {
                    $found[] = $holiday;
                }
            }
        }

        return $found;
    }

    /** @return list<Holiday> les prochains jours fériés à partir d'une date (incluse) */
    public function upcoming(DateTimeImmutable $from, int $count): array
    {
        $found = [];
        for ($year = (int) $from->format('Y'); $year <= (int) $from->format('Y') + 1 && count($found) < $count; $year++) {
            foreach ($this->forYear($year) as $key => $holiday) {
                if ($key >= $from->format('Y-m-d')) {
                    $found[] = $holiday;
                    if (count($found) === $count) {
                        break;
                    }
                }
            }
        }

        return $found;
    }

    /** Les fêtes religieuses de l'année ont-elles été saisies ? */
    public function hasReligiousDates(int $year): bool
    {
        foreach (array_keys($this->dated) as $key) {
            if (str_starts_with($key, $year . '-')) {
                return true;
            }
        }

        return false;
    }
}
