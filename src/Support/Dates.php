<?php

declare(strict_types=1);

namespace Conges\Support;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;

/** Lecture stricte des dates ISO et mise en forme en français (sans l'extension intl). */
final class Dates
{
    private const MONTHS = [
        1 => 'janvier', 'février', 'mars', 'avril', 'mai', 'juin',
        'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre',
    ];

    private const MONTHS_SHORT = [
        1 => 'janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin',
        'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.',
    ];

    private const WEEKDAYS = [1 => 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi', 'dimanche'];

    private static ?DateTimeZone $timezone = null;

    public static function setTimezone(DateTimeZone $timezone): void
    {
        self::$timezone = $timezone;
    }

    public static function timezone(): DateTimeZone
    {
        return self::$timezone ??= new DateTimeZone('Africa/Casablanca');
    }

    /** "2027-01-12" → date à minuit ; null si la chaîne n'est pas une date valide. */
    public static function parse(?string $value): ?DateTimeImmutable
    {
        if ($value === null || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, self::timezone());
        if ($date === false || $date->format('Y-m-d') !== $value) {
            return null;
        }

        return $date;
    }

    public static function fromDb(string $value): DateTimeImmutable
    {
        return new DateTimeImmutable($value, self::timezone());
    }

    public static function iso(DateTimeInterface $date): string
    {
        return $date->format('Y-m-d');
    }

    public static function stamp(DateTimeInterface $date): string
    {
        return $date->format('Y-m-d H:i:s');
    }

    /** 12/01/2027 */
    public static function short(DateTimeInterface $date): string
    {
        return $date->format('d/m/Y');
    }

    /** 12 janv., 1er mars */
    public static function dayMonth(DateTimeInterface $date): string
    {
        return self::day($date) . ' ' . self::MONTHS_SHORT[(int) $date->format('n')];
    }

    /** mardi 12 janvier 2027 */
    public static function long(DateTimeInterface $date): string
    {
        return self::weekday($date) . ' ' . self::dayMonthYear($date);
    }

    /** 12 janvier 2027 (1er pour le premier du mois) */
    public static function dayMonthYear(DateTimeInterface $date): string
    {
        return self::day($date) . ' ' . self::MONTHS[(int) $date->format('n')] . ' ' . $date->format('Y');
    }

    /** 12, ou 1er pour le premier du mois */
    private static function day(DateTimeInterface $date): string
    {
        $day = (int) $date->format('j');

        return $day === 1 ? '1er' : (string) $day;
    }

    public static function weekday(DateTimeInterface $date): string
    {
        return self::WEEKDAYS[(int) $date->format('N')];
    }

    /** janvier 2027 */
    public static function monthYear(DateTimeInterface $date): string
    {
        return self::MONTHS[(int) $date->format('n')] . ' ' . $date->format('Y');
    }

    public static function monthName(int $month): string
    {
        return self::MONTHS[$month] ?? '';
    }

    public static function monthShort(int $month): string
    {
        return self::MONTHS_SHORT[$month] ?? '';
    }

    /** "du 12 au 16 janv. 2027", "du 30 déc. 2026 au 3 janv. 2027" */
    public static function range(DateTimeInterface $start, DateTimeInterface $end): string
    {
        if ($start->format('Y-m-d') === $end->format('Y-m-d')) {
            return 'le ' . self::dayMonthYear($start);
        }
        if ($start->format('Y-m') === $end->format('Y-m')) {
            return 'du ' . self::day($start) . ' au ' . self::dayMonth($end) . ' ' . $end->format('Y');
        }
        if ($start->format('Y') === $end->format('Y')) {
            return 'du ' . self::dayMonth($start) . ' au ' . self::dayMonth($end) . ' ' . $end->format('Y');
        }

        return 'du ' . self::dayMonth($start) . ' ' . $start->format('Y') . ' au ' . self::dayMonth($end) . ' ' . $end->format('Y');
    }

    /** Écart en jours calendaires (fin − début). */
    public static function diffDays(DateTimeInterface $from, DateTimeInterface $to): int
    {
        $a = new DateTimeImmutable($from->format('Y-m-d'), self::timezone());
        $b = new DateTimeImmutable($to->format('Y-m-d'), self::timezone());

        return (int) $a->diff($b)->format('%r%a');
    }

    /** "il y a 3 jours", "aujourd'hui"… pour les horodatages. */
    public static function relative(DateTimeInterface $moment, DateTimeInterface $now): string
    {
        $days = self::diffDays($moment, $now);

        return match (true) {
            $days <= 0 => "aujourd'hui à " . $moment->format('H:i'),
            $days === 1 => 'hier à ' . $moment->format('H:i'),
            $days < 7 => 'il y a ' . $days . ' jours',
            default => 'le ' . self::short($moment),
        };
    }

    public static function plural(float|int $count, string $singular, ?string $plural = null): string
    {
        return self::number($count) . ' ' . self::agree($count, $singular, $plural ?? $singular . 's');
    }

    /** Accord en nombre : singulier en dessous de 2 (« 1,5 jour disponible »), pluriel au-delà. */
    public static function agree(float|int $count, string $singular, string $plural): string
    {
        return abs($count) >= 2 ? $plural : $singular;
    }

    /** 12 ; 1,5 */
    public static function number(float|int $value): string
    {
        if (is_int($value) || floor($value) === $value) {
            return (string) (int) $value;
        }

        return str_replace('.', ',', rtrim(rtrim(number_format($value, 1, '.', ''), '0'), '.'));
    }
}
