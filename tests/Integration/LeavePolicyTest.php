<?php

declare(strict_types=1);

namespace Conges\Tests\Integration;

use Conges\Calendar\Holiday;
use Conges\Leave\Assessment;
use Conges\Leave\LeaveDraft;
use Conges\Tests\Support\TestOrg;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class LeavePolicyTest extends TestCase
{
    private TestOrg $org;

    protected function setUp(): void
    {
        $this->org = new TestOrg(); // lundi 4 janvier 2027
    }

    /** @param array<string, string> $fields */
    private function assess(string $user, array $fields): Assessment
    {
        [$draft, $errors] = LeaveDraft::fromInput($fields);
        if ($draft === null) {
            throw new RuntimeException(implode(' ', $errors));
        }

        return $this->org->app->policy()->assess($this->org->user($user), $draft);
    }

    public function testWorkingDaysExcludeWeekendsAndHolidays(): void
    {
        $assessment = $this->assess('agent', ['type' => 'annuel', 'debut' => '2027-01-11', 'fin' => '2027-01-17']);

        self::assertTrue($assessment->ok());
        self::assertSame(3, $assessment->days);
        self::assertSame(7, $assessment->calendarDays);
        self::assertSame(["Manifeste de l'indépendance", 'Nouvel an amazigh'], array_map(static fn (Holiday $h): string => $h->label, $assessment->holidays));
        self::assertSame(19.0, $assessment->after());
    }

    public function testOverlapWithAPendingOrApprovedRequestIsRefused(): void
    {
        $this->org->submit('agent', ['type' => 'annuel', 'debut' => '2027-01-18', 'fin' => '2027-01-22']);

        $assessment = $this->assess('agent', ['type' => 'recuperation', 'debut' => '2027-01-21', 'fin' => '2027-01-21']);

        self::assertContains('Vous avez déjà une demande sur cette période : congé annuel du 18 au 22 janv. 2027 (en attente).', $assessment->errors);
    }

    public function testPendingRequestsReserveTheBalance(): void
    {
        $this->org->submit('agent', ['type' => 'annuel', 'debut' => '2027-01-18', 'fin' => '2027-01-29']); // 10 jours

        $assessment = $this->assess('agent', ['type' => 'annuel', 'debut' => '2027-02-01', 'fin' => '2027-02-17']); // 13 jours

        self::assertSame(['Solde insuffisant : 13 jours demandés, 12 disponibles (22 au relevé, dont 10 déjà engagés dans des demandes en attente).'], $assessment->errors);
        self::assertSame(12.0, $assessment->available());
    }

    public function testAnnualLeaveOpensAfterSixMonthsOfService(): void
    {
        $assessment = $this->assess('nouveau', ['type' => 'annuel', 'debut' => '2027-01-18', 'fin' => '2027-01-19']);

        self::assertSame(["Le congé annuel est ouvert après 6 mois d'ancienneté, soit à partir du 01/05/2027."], $assessment->errors);
    }

    public function testPastDatesAreRefusedExceptSickLeaveDeclaredWithin48Hours(): void
    {
        self::assertContains('La date de début est déjà passée.', $this->assess('agent', ['type' => 'annuel', 'debut' => '2026-12-31', 'fin' => '2027-01-05'])->errors);
        self::assertTrue($this->assess('agent', ['type' => 'maladie', 'debut' => '2027-01-02', 'fin' => '2027-01-05'])->ok());
        self::assertSame(
            ["Un arrêt maladie se déclare au plus tard 48 heures après son début : remettez le certificat aux RH, qui l'enregistreront."],
            $this->assess('agent', ['type' => 'maladie', 'debut' => '2026-12-31', 'fin' => '2027-01-05'])->errors,
        );
    }

    public function testLongSickLeaveRequiresAMedicalCertificate(): void
    {
        $fields = ['type' => 'maladie', 'debut' => '2027-01-04', 'fin' => '2027-01-08']; // 5 jours ouvrés

        self::assertSame(["Au-delà de 4 jours d'arrêt, un certificat médical est exigé : cochez la case une fois le certificat remis aux RH."], $this->assess('agent', $fields)->errors);
        self::assertTrue($this->assess('agent', $fields + ['certificat' => '1'])->ok());
    }

    public function testBirthLeaveIsThreeDaysWithinAMonthOfTheBirth(): void
    {
        self::assertTrue($this->assess('agent', ['type' => 'naissance', 'date_evenement' => '2027-01-02', 'debut' => '2027-01-05', 'fin' => '2027-01-07'])->ok());
        self::assertContains('Indiquez la date de naissance.', $this->assess('agent', ['type' => 'naissance', 'debut' => '2027-01-05', 'fin' => '2027-01-07'])->errors);
        self::assertContains(
            'Le congé de naissance se prend dans les 30 jours qui suivent la naissance.',
            $this->assess('agent', ['type' => 'naissance', 'date_evenement' => '2026-11-20', 'debut' => '2027-01-05', 'fin' => '2027-01-07'])->errors,
        );
        self::assertContains(
            'Le congé de naissance est de 3 jours.',
            $this->assess('agent', ['type' => 'naissance', 'date_evenement' => '2027-01-02', 'debut' => '2027-01-05', 'fin' => '2027-01-08'])->errors,
        );
    }

    public function testFamilyEventsFollowTheLegalDurations(): void
    {
        self::assertContains("Précisez l'événement familial.", $this->assess('agent', ['type' => 'evenement_familial', 'debut' => '2027-01-18', 'fin' => '2027-01-19'])->errors);
        self::assertTrue($this->assess('agent', ['type' => 'evenement_familial', 'evenement' => 'mariage', 'debut' => '2027-01-18', 'fin' => '2027-01-21'])->ok());
        self::assertSame(
            ['Mariage du salarié : 4 jours au maximum.'],
            $this->assess('agent', ['type' => 'evenement_familial', 'evenement' => 'mariage', 'debut' => '2027-01-18', 'fin' => '2027-01-22'])->errors,
        );
    }

    public function testPilgrimageIsGrantedOnce(): void
    {
        $request = $this->org->submit('rh', ['type' => 'pelerinage', 'debut' => '2027-05-03', 'fin' => '2027-05-21']);
        $this->org->decide('directeur', $request->id);

        self::assertSame(["Le congé de pèlerinage n'est accordé qu'une fois dans la carrière."], $this->assess('rh', ['type' => 'pelerinage', 'debut' => '2028-05-01', 'fin' => '2028-05-05'])->errors);
    }

    public function testUnpaidLeaveNeedsAReason(): void
    {
        self::assertSame(['Précisez le motif du congé sans solde.'], $this->assess('agent', ['type' => 'sans_solde', 'debut' => '2027-01-18', 'fin' => '2027-01-19'])->errors);
        self::assertTrue($this->assess('agent', ['type' => 'sans_solde', 'debut' => '2027-01-18', 'fin' => '2027-01-19', 'motif' => 'Déménagement familial'])->ok());
    }

    public function testMaternityLastsFourteenCalendarWeeks(): void
    {
        $assessment = $this->assess('agent', ['type' => 'maternite', 'debut' => '2027-02-01']);

        self::assertTrue($assessment->ok());
        self::assertSame(98, $assessment->days);
        self::assertSame('2027-05-09', $assessment->end->format('Y-m-d'));
        self::assertNull($assessment->available(), 'La maternité ne touche pas au solde annuel.');
    }

    public function testWarningsDoNotBlockTheRequest(): void
    {
        $short = $this->assess('agent', ['type' => 'annuel', 'debut' => '2027-01-06', 'fin' => '2027-01-06']);
        self::assertTrue($short->ok());
        self::assertSame(['Préavis court : le congé commence dans 2 jours (7 jours conseillés).'], $short->warnings);

        $lunar = $this->assess('agent', ['type' => 'annuel', 'debut' => '2027-03-08', 'fin' => '2027-03-12']);
        self::assertSame(3, $lunar->days);
        self::assertSame(['2 jours fériés de la période sont prévisionnels : le décompte sera ajusté si leurs dates changent.'], $lunar->warnings, 'Les deux jours de l\'Aïd Al Fitr 2027 sont prévisionnels.');

        $unknown = $this->assess('agent', ['type' => 'annuel', 'debut' => '2029-01-15', 'fin' => '2029-01-16']);
        self::assertContains('Les fêtes religieuses de 2029 ne sont pas encore saisies : le décompte pourra être ajusté par les RH.', $unknown->warnings);
    }

    public function testPeriodsWithoutWorkingDaysOrInvertedAreRefused(): void
    {
        self::assertContains('La période ne contient aucun jour ouvré (week-end ou jours fériés).', $this->assess('agent', ['type' => 'annuel', 'debut' => '2027-01-09', 'fin' => '2027-01-11'])->errors);
        self::assertContains('La date de fin précède la date de début.', $this->assess('agent', ['type' => 'annuel', 'debut' => '2027-01-20', 'fin' => '2027-01-18'])->errors);
    }
}
