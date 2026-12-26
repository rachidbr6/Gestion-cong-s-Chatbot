<?php

declare(strict_types=1);

namespace Conges\Repository;

use Conges\Calendar\Holiday;
use Conges\Database\Db;
use Conges\Support\Dates;
use DateTimeImmutable;

/** Jours fériés datés (fêtes religieuses, journées exceptionnelles) saisis par les RH. */
final class HolidayRepository
{
    public function __construct(private readonly Db $db)
    {
    }

    /** @return list<Holiday> */
    public function all(): array
    {
        return array_map(
            static fn (array $row): Holiday => new Holiday(
                Dates::fromDb((string) $row['holiday_date'])->setTime(0, 0),
                (string) $row['label'],
                'religieux',
                (bool) $row['confirmed'],
            ),
            $this->db->all('SELECT * FROM holidays ORDER BY holiday_date'),
        );
    }

    public function save(DateTimeImmutable $date, string $label, bool $confirmed): void
    {
        $this->db->transaction(function () use ($date, $label, $confirmed): void {
            $this->db->run('DELETE FROM holidays WHERE holiday_date = ?', [Dates::iso($date)]);
            $this->db->insert('holidays', [
                'holiday_date' => Dates::iso($date),
                'label' => $label,
                'confirmed' => $confirmed ? 1 : 0,
            ]);
        });
    }

    public function confirm(DateTimeImmutable $date): bool
    {
        return $this->db->update('holidays', ['confirmed' => 1], 'holiday_date = :d', ['d' => Dates::iso($date)]) === 1;
    }

    public function delete(DateTimeImmutable $date): bool
    {
        return $this->db->run('DELETE FROM holidays WHERE holiday_date = ?', [Dates::iso($date)])->rowCount() === 1;
    }
}
