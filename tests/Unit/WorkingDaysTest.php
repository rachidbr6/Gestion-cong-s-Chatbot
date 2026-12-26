<?php

declare(strict_types=1);

namespace Conges\Tests\Unit;

use Conges\Calendar\Holiday;
use Conges\Calendar\HolidayCalendar;
use Conges\Calendar\WorkingDays;
use Conges\Config;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class WorkingDaysTest extends TestCase
{
    private WorkingDays $days;

    protected function setUp(): void
    {
        /** @var array<string, array{label: string, since?: int}> $fixed */
        $fixed = Config::load(dirname(__DIR__, 2) . '/config')->array('calendar.fixed_holidays');
        $this->days = new WorkingDays(new HolidayCalendar($fixed, [
            new Holiday(new DateTimeImmutable('2027-03-10'), 'Aïd Al Fitr', 'religieux', false),
        ]));
    }

    public function testHolidaysAndWeekendsAreNotCounted(): void
    {
        // Du lundi 11 au vendredi 15 janvier 2027 : le 11 et le 14 sont fériés.
        $breakdown = $this->days->breakdown(new DateTimeImmutable('2027-01-11'), new DateTimeImmutable('2027-01-17'));

        self::assertSame(3, $breakdown['working']);
        self::assertSame(7, $breakdown['calendar']);
        self::assertSame(2, $breakdown['weekend']);
        self::assertSame(["Manifeste de l'indépendance", 'Nouvel an amazigh'], array_map(static fn (Holiday $h): string => $h->label, $breakdown['holidays']));
    }

    /** @return iterable<string, array{string, bool}> */
    public static function holidaySince(): iterable
    {
        yield 'Nouvel an amazigh avant 2024' => ['2022-01-14', true];
        yield 'Nouvel an amazigh depuis 2024' => ['2025-01-14', false];
        yield "Fête de l'Unité avant 2026" => ['2025-10-31', true];
        yield "Fête de l'Unité depuis 2026" => ['2028-10-31', false];
    }

    #[DataProvider('holidaySince')]
    public function testHolidaysApplyFromTheirFirstYear(string $date, bool $working): void
    {
        self::assertSame($working, $this->days->isWorkingDay(new DateTimeImmutable($date)));
    }

    public function testReligiousHolidayEnteredByHrIsExcluded(): void
    {
        $holiday = $this->days->calendar()->on(new DateTimeImmutable('2027-03-10'));

        self::assertNotNull($holiday);
        self::assertFalse($holiday->confirmed);
        self::assertSame(4, $this->days->count(new DateTimeImmutable('2027-03-08'), new DateTimeImmutable('2027-03-12')));
    }

    public function testEndAfterSkipsNonWorkingDays(): void
    {
        // 3 jours ouvrés à partir du lundi 11 janvier 2027 (férié) : 12, 13 et 15.
        self::assertSame('2027-01-15', $this->days->endAfter(new DateTimeImmutable('2027-01-11'), 3)->format('Y-m-d'));
        // Un vendredi plus un jour ouvré : le lundi suivant.
        self::assertSame('2027-01-18', $this->days->endAfter(new DateTimeImmutable('2027-01-15'), 2)->format('Y-m-d'));
    }

    public function testUpcomingListsTheNextHolidaysInOrder(): void
    {
        $labels = array_map(
            static fn (Holiday $h): string => $h->date->format('m-d') . ' ' . $h->label,
            $this->days->calendar()->upcoming(new DateTimeImmutable('2026-12-26'), 3),
        );

        self::assertSame(['01-01 Nouvel an', "01-11 Manifeste de l'indépendance", '01-14 Nouvel an amazigh'], $labels);
    }
}
