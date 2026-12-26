<?php

declare(strict_types=1);

namespace Conges\Tests\Unit;

use Conges\Domain\LeaveType;
use Conges\Leave\LeaveDraft;
use PHPUnit\Framework\TestCase;

final class LeaveDraftTest extends TestCase
{
    public function testValidFormBecomesADraft(): void
    {
        [$draft, $errors] = LeaveDraft::fromInput([
            'type' => 'maladie',
            'debut' => '2027-01-11',
            'fin' => '2027-01-13',
            'motif' => '  Grippe  ',
            'certificat' => '1',
        ]);

        self::assertSame([], $errors);
        self::assertNotNull($draft);
        self::assertSame(LeaveType::Maladie, $draft->type);
        self::assertSame('2027-01-13', $draft->end?->format('Y-m-d'));
        self::assertSame('Grippe', $draft->reason);
        self::assertTrue($draft->certificate);
    }

    public function testEveryProblemIsReportedAtOnce(): void
    {
        [$draft, $errors] = LeaveDraft::fromInput([
            'type' => 'vacances',
            'debut' => '2027-02-30',
            'fin' => 'demain',
            'motif' => str_repeat('a', 501),
        ]);

        self::assertNull($draft);
        self::assertCount(4, $errors);
        self::assertContains('Choisissez un type de congé.', $errors);
        self::assertContains('Le motif ne doit pas dépasser 500 caractères.', $errors);
    }

    public function testMaternityNeedsNoEndDate(): void
    {
        [$draft, $errors] = LeaveDraft::fromInput(['type' => 'maternite', 'debut' => '2027-02-01']);

        self::assertSame([], $errors);
        self::assertNull($draft?->end);
    }

    public function testNonStringFieldsAreIgnored(): void
    {
        [$draft, $errors] = LeaveDraft::fromInput(['type' => ['annuel'], 'debut' => 20270111]);

        self::assertNull($draft);
        self::assertContains('Choisissez un type de congé.', $errors);
    }
}
