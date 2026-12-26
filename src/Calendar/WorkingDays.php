<?php

declare(strict_types=1);

namespace Conges\Calendar;

use DateTimeImmutable;

/** Décompte des jours ouvrés : jours travaillés de la semaine, hors jours fériés. */
final class WorkingDays
{
    /** @param list<int> $weekdays jours travaillés, ISO-8601 (1 = lundi) */
    public function __construct(
        private readonly HolidayCalendar $calendar,
        private readonly array $weekdays = [1, 2, 3, 4, 5],
    ) {
    }

    public function calendar(): HolidayCalendar
    {
        return $this->calendar;
    }

    public function isWorkingWeekday(DateTimeImmutable $day): bool
    {
        return in_array((int) $day->format('N'), $this->weekdays, true);
    }

    public function isWorkingDay(DateTimeImmutable $day): bool
    {
        return $this->isWorkingWeekday($day) && $this->calendar->on($day) === null;
    }

    public function count(DateTimeImmutable $start, DateTimeImmutable $end): int
    {
        return $this->breakdown($start, $end)['working'];
    }

    /**
     * @return array{working: int, calendar: int, weekend: int, holidays: list<Holiday>}
     *         holidays : jours fériés tombant un jour travaillé (donc exclus du décompte)
     */
    public function breakdown(DateTimeImmutable $start, DateTimeImmutable $end): array
    {
        $working = 0;
        $weekend = 0;
        $calendarDays = 0;
        $holidays = [];
        for ($day = $start->setTime(0, 0); $day <= $end; $day = $day->modify('+1 day')) {
            $calendarDays++;
            if (!$this->isWorkingWeekday($day)) {
                $weekend++;
                continue;
            }
            $holiday = $this->calendar->on($day);
            if ($holiday !== null) {
                $holidays[] = $holiday;
                continue;
            }
            $working++;
        }

        return ['working' => $working, 'calendar' => $calendarDays, 'weekend' => $weekend, 'holidays' => $holidays];
    }

    /** @return list<DateTimeImmutable> */
    public function daysBetween(DateTimeImmutable $start, DateTimeImmutable $end): array
    {
        $days = [];
        for ($day = $start->setTime(0, 0); $day <= $end; $day = $day->modify('+1 day')) {
            if ($this->isWorkingDay($day)) {
                $days[] = $day;
            }
        }

        return $days;
    }

    /** Date de fin pour n jours ouvrés à partir d'un début (le début compte s'il est ouvré). */
    public function endAfter(DateTimeImmutable $start, int $workingDays): DateTimeImmutable
    {
        $day = $start->setTime(0, 0);
        $counted = 0;
        $last = $day;
        for ($guard = 0; $counted < $workingDays && $guard < 400; $guard++, $day = $day->modify('+1 day')) {
            if ($this->isWorkingDay($day)) {
                $counted++;
                $last = $day;
            }
        }

        return $last;
    }
}
