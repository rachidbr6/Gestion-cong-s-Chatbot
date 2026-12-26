<?php

declare(strict_types=1);

namespace Conges\Http;

use Conges\Support\Dates;

/**
 * Graphiques SVG rendus côté serveur (aucune bibliothèque, compatibles avec
 * la politique de sécurité du contenu) : barres empilées par mois et barres
 * horizontales. Chaque marque porte une info-bulle (survol ou clavier) ; les
 * gabarits ajoutent la vue en tableau.
 */
final class Charts
{
    /**
     * @param array<int, array<string, int|float>> $months 1..12 => [famille => jours]
     * @param array<string, string> $families famille => libellé, de bas en haut
     */
    public static function stackedMonths(array $months, array $families, string $label): string
    {
        $width = 1040;
        $height = 330;
        [$left, $right, $top, $bottom] = [46, 8, 30, 32];
        $plotW = $width - $left - $right;
        $plotH = $height - $top - $bottom;
        $totals = array_map(static fn (array $m): float => (float) array_sum($m), $months);
        $max = $totals === [] ? 0.0 : max($totals);
        [$yMax, $step] = self::niceScale($max);
        $band = $plotW / 12;
        $barW = min(44.0, $band * 0.5);
        $base = $top + $plotH;
        $gap = 2.0;

        $svg = sprintf('<svg class="chart" viewBox="0 0 %d %d" role="img" aria-label="%s">', $width, $height, View::escape($label));
        for ($tick = 0.0; $tick <= $yMax + 1e-9; $tick += $step) {
            $y = $base - $tick / $yMax * $plotH;
            $svg .= sprintf('<line class="%s" x1="%d" x2="%d" y1="%.1f" y2="%.1f"/>', $tick === 0.0 ? 'axis' : 'grid', $left, $width - $right, $y, $y);
            $svg .= sprintf('<text class="tick" x="%d" y="%.1f" text-anchor="end" dominant-baseline="middle">%s</text>', $left - 8, $y, View::escape(Dates::number($tick)));
        }
        $peak = $max > 0 ? (int) array_search($max, $totals, true) : 0;
        foreach ($months as $month => $values) {
            $x = $left + $band * ($month - 1) + ($band - $barW) / 2;
            $cumulative = 0.0;
            $last = null;
            foreach (array_keys($families) as $family) {
                if ((float) ($values[$family] ?? 0) > 0) {
                    $last = $family;
                }
            }
            $index = 0;
            foreach (array_keys($families) as $family) {
                $value = (float) ($values[$family] ?? 0);
                if ($value <= 0) {
                    continue;
                }
                $h = $value / $yMax * $plotH;
                $y1 = $base - $cumulative - $h;
                $y2 = $base - $cumulative - ($index > 0 ? $gap : 0.0);
                $cumulative += $h;
                $index++;
                if ($y2 - $y1 < 0.8) {
                    continue;
                }
                $svg .= $family === $last
                    ? sprintf('<path class="viz-%s" d="%s"/>', View::escape($family), self::roundedTop($x, $y1, $barW, $y2 - $y1, 4.0))
                    : sprintf('<rect class="viz-%s" x="%.1f" y="%.1f" width="%.1f" height="%.1f"/>', View::escape($family), $x, $y1, $barW, $y2 - $y1);
            }
            $svg .= sprintf(
                '<text class="tick" x="%.1f" y="%d" text-anchor="middle">%s</text>',
                $left + $band * ($month - 0.5),
                $height - 9,
                View::escape(Dates::monthShort($month)),
            );
            if ($month === $peak && $max > 0) {
                $svg .= sprintf(
                    '<text class="value-label" x="%.1f" y="%.1f" text-anchor="middle">%s</text>',
                    $x + $barW / 2,
                    $base - $totals[$month] / $yMax * $plotH - 8,
                    View::escape(Dates::plural($totals[$month], 'jour')),
                );
            }
            $parts = [];
            foreach ($families as $family => $name) {
                $parts[] = $name . ' : ' . Dates::number((float) ($values[$family] ?? 0));
            }
            $tip = ucfirst(Dates::monthName($month)) . ' : ' . Dates::plural($totals[$month], 'jour') . ' (' . implode(', ', $parts) . ')';
            $svg .= sprintf(
                '<rect class="hit" x="%.1f" y="%d" width="%.1f" height="%d" tabindex="0" data-tip="%s" aria-label="%s"/>',
                $left + $band * ($month - 1),
                $top,
                $band,
                $plotH,
                View::escape($tip),
                View::escape($tip),
            );
        }

        return $svg . '</svg>';
    }

    /**
     * Barres horizontales, une série, libellé et valeur affichés.
     *
     * @param list<array{label: string, value: float, text: string, tip?: string}> $rows
     */
    public static function horizontalBars(array $rows, string $label, string $class = 'viz-annuel'): string
    {
        $width = 560;
        $rowH = 30;
        $labelW = 190;
        $valueW = 110;
        $height = max(1, count($rows)) * $rowH + 6;
        $max = $rows === [] ? 0.0 : max(array_map(static fn (array $r): float => $r['value'], $rows));
        $plotW = $width - $labelW - $valueW;

        $svg = sprintf('<svg class="chart chart-bars" viewBox="0 0 %d %d" role="img" aria-label="%s">', $width, $height, View::escape($label));
        $svg .= sprintf('<line class="axis" x1="%d" x2="%d" y1="2" y2="%d"/>', $labelW, $labelW, $height - 4);
        foreach ($rows as $i => $row) {
            $y = 4 + $i * $rowH;
            $w = $max > 0 ? max(2.0, $row['value'] / $max * $plotW) : 0.0;
            $svg .= sprintf('<text class="bar-label" x="%d" y="%.1f" text-anchor="end" dominant-baseline="middle">%s</text>', $labelW - 10, $y + $rowH / 2 - 2, View::escape(self::shorten($row['label'], 26)));
            if ($w > 0) {
                $svg .= sprintf('<path class="%s" d="%s"/>', View::escape($class), self::roundedRight((float) $labelW, $y + 6, $w, $rowH - 16, 4.0));
            }
            $svg .= sprintf('<text class="value-label" x="%.1f" y="%.1f" dominant-baseline="middle">%s</text>', $labelW + $w + 8, $y + $rowH / 2 - 2, View::escape($row['text']));
            $tip = $row['tip'] ?? ($row['label'] . ' : ' . $row['text']);
            $svg .= sprintf('<rect class="hit" x="0" y="%d" width="%d" height="%d" tabindex="0" data-tip="%s" aria-label="%s"/>', $y, $width, $rowH, View::escape($tip), View::escape($tip));
        }

        return $svg . '</svg>';
    }

    /** @return array{0: float, 1: float} maximum de l'axe et pas des graduations */
    public static function niceScale(float $max): array
    {
        if ($max <= 0) {
            return [5.0, 1.0];
        }
        $raw = $max / 4;
        $magnitude = 10 ** floor(log10($raw));
        $step = $magnitude;
        foreach ([1, 2, 2.5, 5, 10] as $factor) {
            if ($factor * $magnitude >= $raw) {
                $step = $factor * $magnitude;
                break;
            }
        }

        return [ceil($max / $step) * $step, $step];
    }

    private static function roundedTop(float $x, float $y, float $w, float $h, float $r): string
    {
        $r = min($r, $w / 2, $h);

        return sprintf(
            'M%.1f %.1fV%.1fQ%.1f %.1f %.1f %.1fH%.1fQ%.1f %.1f %.1f %.1fV%.1fZ',
            $x, $y + $h, $y + $r, $x, $y, $x + $r, $y, $x + $w - $r, $x + $w, $y, $x + $w, $y + $r, $y + $h,
        );
    }

    private static function roundedRight(float $x, float $y, float $w, float $h, float $r): string
    {
        $r = min($r, $h / 2, $w);

        return sprintf(
            'M%.1f %.1fH%.1fQ%.1f %.1f %.1f %.1fV%.1fQ%.1f %.1f %.1f %.1fH%.1fZ',
            $x, $y, $x + $w - $r, $x + $w, $y, $x + $w, $y + $r, $y + $h - $r, $x + $w, $y + $h, $x + $w - $r, $y + $h, $x,
        );
    }

    private static function shorten(string $text, int $length): string
    {
        return mb_strlen($text) > $length ? rtrim(mb_substr($text, 0, $length - 1)) . '…' : $text;
    }
}
