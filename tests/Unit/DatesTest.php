<?php

declare(strict_types=1);

namespace Conges\Tests\Unit;

use Conges\Support\Dates;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class DatesTest extends TestCase
{
    public function testNumbersUseFrenchDecimalComma(): void
    {
        self::assertSame('12', Dates::number(12.0));
        self::assertSame('1,5', Dates::number(1.5));
        self::assertSame('-2,5', Dates::number(-2.5));
    }

    public function testAgreementIsSingularBelowTwo(): void
    {
        self::assertSame('0 jour', Dates::plural(0, 'jour'));
        self::assertSame('1,5 jour', Dates::plural(1.5, 'jour'));
        self::assertSame('2 jours', Dates::plural(2, 'jour'));
        self::assertSame('1 jour ouvré', Dates::plural(1, 'jour ouvré', 'jours ouvrés'));
        self::assertSame('disponible', Dates::agree(1.5, 'disponible', 'disponibles'));
        self::assertSame('disponibles', Dates::agree(2, 'disponible', 'disponibles'));
    }

    public function testRangesAreWrittenInFrench(): void
    {
        self::assertSame('du 11 au 15 janv. 2027', Dates::range(new DateTimeImmutable('2027-01-11'), new DateTimeImmutable('2027-01-15')));
        self::assertSame('du 30 déc. 2026 au 1er janv. 2027', Dates::range(new DateTimeImmutable('2026-12-30'), new DateTimeImmutable('2027-01-01')));
        self::assertSame('le 31 décembre 2026', Dates::range(new DateTimeImmutable('2026-12-31'), new DateTimeImmutable('2026-12-31')));
    }

    public function testParseRejectsImpossibleDates(): void
    {
        self::assertNull(Dates::parse('2027-02-30'));
        self::assertNull(Dates::parse('12/01/2027'));
        self::assertNull(Dates::parse(''));
        self::assertSame('2027-02-28', Dates::parse('2027-02-28')?->format('Y-m-d'));
    }
}
