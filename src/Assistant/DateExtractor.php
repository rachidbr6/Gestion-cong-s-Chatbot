<?php

declare(strict_types=1);

namespace Conges\Assistant;

use Conges\Support\Dates;
use DateTimeImmutable;

/**
 * Repère les dates écrites en français dans une question : « 12/01 »,
 * « 12/01/2027 », « 2027-01-12 », « 3 mars », « 1er avril 2027 »,
 * « du 12 au 16 janvier », « demain ». Sans année, la prochaine occurrence est retenue.
 */
final class DateExtractor
{
    private const MONTHS = [
        'janvier' => 1, 'janv' => 1, 'fevrier' => 2, 'fevr' => 2, 'fev' => 2, 'mars' => 3, 'avril' => 4, 'avr' => 4,
        'mai' => 5, 'juin' => 6, 'juillet' => 7, 'juil' => 7, 'aout' => 8, 'septembre' => 9, 'sept' => 9,
        'octobre' => 10, 'oct' => 10, 'novembre' => 11, 'nov' => 11, 'decembre' => 12, 'dec' => 12,
    ];

    private const WEEKDAYS = '(?:lundi|mardi|mercredi|jeudi|vendredi|samedi|dimanche)';

    public function __construct(private readonly DateTimeImmutable $today)
    {
    }

    /** @return list<DateTimeImmutable> dates trouvées, dans l'ordre du texte */
    public function extract(string $text): array
    {
        $folded = TextNormalizer::fold($text);
        $found = [];
        $months = implode('|', array_keys(self::MONTHS));

        // « du 12 au 16 janvier (2027) », « entre le 3 et le 7 mars »
        $folded = (string) preg_replace_callback(
            '~\b(?:du|entre le|entre)\s+(?:' . self::WEEKDAYS . '\s+)?(\d{1,2}|1er)\s+(?:au|et le|et|a)\s+(?:' . self::WEEKDAYS . '\s+)?(\d{1,2})\s+(' . $months . ')\b(?:\s+(\d{4}))?~',
            function (array $m) use (&$found): string {
                $month = self::MONTHS[$m[3]];
                $year = isset($m[4]) ? (int) $m[4] : null; // groupe final : absent s'il n'a rien capturé
                // L'année se déduit de la fin de période : le début reste dans la même année.
                $end = $this->resolve((int) $m[2], $month, $year);
                if ($end !== null) {
                    $start = $this->resolve($m[1] === '1er' ? 1 : (int) $m[1], $month, (int) $end->format('Y'));
                    if ($start !== null) {
                        $found[] = ['date' => $start, 'at' => -2];
                    }
                    $found[] = ['date' => $end, 'at' => -1];
                }

                return ' ';
            },
            $folded,
        );

        // 2027-01-12
        preg_match_all('~\b(\d{4})-(\d{2})-(\d{2})\b~', $folded, $iso, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        foreach ($iso as $m) {
            $this->push($found, (int) $m[3][0], (int) $m[2][0], (int) $m[1][0], $m[0][1]);
        }
        // 12/01 ou 12/01/2027
        preg_match_all('~\b(\d{1,2})/(\d{1,2})(?:/(\d{2,4}))?\b~', $folded, $slash, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        foreach ($slash as $m) {
            $year = isset($m[3]) ? (int) $m[3][0] : null;
            if ($year !== null && $year < 100) {
                $year += 2000;
            }
            $this->push($found, (int) $m[1][0], (int) $m[2][0], $year, $m[0][1]);
        }
        // 12 janvier (2027), 1er mars
        preg_match_all('~\b(\d{1,2}|1er|premier)\s+(' . $months . ')\b(?:\s+(\d{4}))?~', $folded, $named, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        foreach ($named as $m) {
            $day = in_array($m[1][0], ['1er', 'premier'], true) ? 1 : (int) $m[1][0];
            $year = isset($m[3]) ? (int) $m[3][0] : null;
            $this->push($found, $day, self::MONTHS[$m[2][0]], $year, $m[0][1]);
        }
        // relatifs
        foreach (['apres demain' => 2, 'aujourd hui' => 0, 'demain' => 1] as $word => $offset) {
            $position = strpos($folded, $word);
            if ($position !== false) {
                $found[] = ['date' => $this->today->modify('+' . $offset . ' days'), 'at' => $position];
                $folded = str_replace($word, ' ', $folded);
            }
        }

        usort($found, static fn (array $a, array $b): int => $a['at'] <=> $b['at']);
        $dates = [];
        foreach ($found as $item) {
            $dates[$item['date']->format('Y-m-d')] = $item['date'];
        }

        return array_values($dates);
    }

    /** @param list<array{date: DateTimeImmutable, at: int}> $found */
    private function push(array &$found, int $day, int $month, ?int $year, int $position): void
    {
        $date = $this->resolve($day, $month, $year);
        if ($date !== null) {
            $found[] = ['date' => $date, 'at' => $position];
        }
    }

    private function resolve(int $day, int $month, ?int $year): ?DateTimeImmutable
    {
        $candidate = $year ?? (int) $this->today->format('Y');
        $date = DateTimeImmutable::createFromFormat('!Y-n-j', $candidate . '-' . $month . '-' . $day, Dates::timezone());
        if ($date === false || (int) $date->format('j') !== $day || (int) $date->format('n') !== $month) {
            return null;
        }
        // Sans année : une date déjà passée depuis plus d'un mois désigne l'an prochain.
        if ($year === null && Dates::diffDays($date, $this->today) > 30) {
            $date = $date->modify('+1 year');
        }

        return $date;
    }
}
