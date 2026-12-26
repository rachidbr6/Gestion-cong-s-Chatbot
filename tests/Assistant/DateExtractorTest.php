<?php

declare(strict_types=1);

namespace Conges\Tests\Assistant;

use Conges\Assistant\DateExtractor;
use Conges\Assistant\TextNormalizer;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DateExtractorTest extends TestCase
{
    /** @return iterable<string, array{string, list<string>}> */
    public static function phrases(): iterable
    {
        // « Aujourd'hui » : samedi 26 décembre 2026.
        yield 'période dans le mois suivant' => ['du 12 au 16 janvier', ['2027-01-12', '2027-01-16']];
        yield 'période à cheval sur deux années' => ['du 28 décembre au 3 janvier', ['2026-12-28', '2027-01-03']];
        yield 'entre … et … avec année' => ['entre le 3 et le 7 mars 2027', ['2027-03-03', '2027-03-07']];
        yield 'premier du mois' => ['le 1er mai on travaille ?', ['2027-05-01']];
        yield 'format court' => ['je pars le 12/01', ['2027-01-12']];
        yield 'format ISO' => ['du 2027-02-08 au 2027-02-12', ['2027-02-08', '2027-02-12']];
        yield 'jours de la semaine' => ['du lundi 11 au vendredi 15 janvier', ['2027-01-11', '2027-01-15']];
        yield 'relatif' => ['et demain ?', ['2026-12-27']];
        yield 'date impossible ignorée' => ['le 31 février', []];
        yield 'sans date' => ['combien de jours il me reste ?', []];
    }

    /** @param list<string> $expected */
    #[DataProvider('phrases')]
    public function testDatesAreReadInTheNextOccurrence(string $phrase, array $expected): void
    {
        $dates = (new DateExtractor(new DateTimeImmutable('2026-12-26')))->extract($phrase);

        self::assertSame($expected, array_map(static fn (DateTimeImmutable $d): string => $d->format('Y-m-d'), $dates));
    }

    public function testFoldingRemovesAccentsAndPunctuation(): void
    {
        self::assertSame('ou en est ma demande', TextNormalizer::fold('Où en est   ma demande ?!'));
        self::assertSame('l aid al fitr', TextNormalizer::fold("L'Aïd Al Fitr"));
        self::assertSame('du 12/01 au 2027-01-15', TextNormalizer::fold('Du 12/01 au 2027-01-15 !'), 'Les séparateurs de dates sont conservés.');
    }
}
