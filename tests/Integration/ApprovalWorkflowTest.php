<?php

declare(strict_types=1);

namespace Conges\Tests\Integration;

use Conges\Domain\Role;
use Conges\Domain\Status;
use Conges\Errors\HttpError;
use Conges\Errors\ValidationFailed;
use Conges\Tests\Support\TestOrg;
use PHPUnit\Framework\TestCase;

final class ApprovalWorkflowTest extends TestCase
{
    private TestOrg $org;

    protected function setUp(): void
    {
        $this->org = new TestOrg();
    }

    public function testAnnualLeaveGoesThroughThreeLevelsAndIsDebitedOnlyAtTheEnd(): void
    {
        $request = $this->org->submit('agent', ['type' => 'annuel', 'debut' => '2027-01-18', 'fin' => '2027-01-22']);

        self::assertSame(5, $request->days);
        self::assertSame(Role::ChefService, $request->stage);
        self::assertSame(22.0, $this->org->balance('agent'), 'Une demande en attente ne débite pas le relevé.');
        self::assertSame(17.0, $this->org->app->balances()->of($this->org->id('agent'), 'annuel')['available']);
        self::assertSame(['Nouvelle demande de Agent Test : congé annuel du 18 au 22 janv. 2027, 5 jours.'], $this->org->notifications('chef'));

        $request = $this->org->decide('chef', $request->id);
        self::assertSame(Role::ChefDepartement, $request->stage);
        $request = $this->org->decide('cheffe', $request->id);
        self::assertSame(Role::Rh, $request->stage);
        self::assertCount(1, $this->org->notifications('rh2'), 'Tous les agents RH sont prévenus au niveau RH.');
        $request = $this->org->decide('rh', $request->id, 'valider', 'Bon congé');

        self::assertSame(Status::Approuvee, $request->status);
        self::assertNull($request->stage);
        self::assertSame(17.0, $this->org->balance('agent'));
        self::assertSame(['demande_soumise', 'niveau_valide', 'niveau_valide', 'demande_approuvee'], $this->org->audit($request->id));
        self::assertStringContainsString('est approuvée', implode("\n", $this->org->notifications('agent')));
        self::assertStringContainsString('Absence confirmée', implode("\n", $this->org->notifications('chef')));
    }

    public function testOnlyTheApproverOfTheCurrentLevelCanDecide(): void
    {
        $request = $this->org->submit('agent', ['type' => 'annuel', 'debut' => '2027-01-18', 'fin' => '2027-01-19']);

        foreach (['agent', 'collegue', 'cheffe', 'rh', 'directeur'] as $intruder) {
            try {
                $this->org->decide($intruder, $request->id);
                self::fail("$intruder ne devrait pas pouvoir décider au niveau chef de service.");
            } catch (HttpError $e) {
                self::assertSame(403, $e->status);
            }
        }

        $this->org->decide('chef', $request->id);
        $this->expectExceptionObject(new HttpError(403, "Cette demande n'est pas à votre niveau de validation."));
        $this->org->decide('chef', $request->id);
    }

    public function testADecidedRequestCannotBeDecidedAgain(): void
    {
        $request = $this->org->submit('rh', ['type' => 'annuel', 'debut' => '2027-01-18', 'fin' => '2027-01-19']);
        $this->org->decide('directeur', $request->id);

        try {
            $this->org->decide('directeur', $request->id);
            self::fail('Une demande approuvée ne se décide pas deux fois.');
        } catch (HttpError $e) {
            self::assertSame(409, $e->status);
        }
    }

    public function testRejectionNeedsAReasonAndFreesThePeriod(): void
    {
        $request = $this->org->submit('agent', ['type' => 'annuel', 'debut' => '2027-01-18', 'fin' => '2027-01-22']);

        try {
            $this->org->decide('chef', $request->id, 'rejeter', '   ');
            self::fail('Un rejet sans motif doit être refusé.');
        } catch (ValidationFailed $e) {
            self::assertSame(["Indiquez le motif du rejet : il sera communiqué à l'agent."], $e->errors);
        }

        $request = $this->org->decide('chef', $request->id, 'rejeter', 'Période chargée');
        self::assertSame(Status::Rejetee, $request->status);
        self::assertSame(22.0, $this->org->balance('agent'));
        self::assertStringContainsString("«\u{00A0}Période chargée\u{00A0}»", implode("\n", $this->org->notifications('agent')));

        $again = $this->org->submit('agent', ['type' => 'annuel', 'debut' => '2027-01-18', 'fin' => '2027-01-22']);
        self::assertSame(Status::EnAttente, $again->status, 'Une demande rejetée ne bloque plus la période.');
    }

    public function testLeaveOfRightGoesToHrAndInformsTheHeadOfService(): void
    {
        $request = $this->org->submit('agent', ['type' => 'maladie', 'debut' => '2027-01-04', 'fin' => '2027-01-05']);

        self::assertSame([Role::Rh], $request->chain);
        self::assertSame(['Pour information : Agent Test a déclaré un congé de maladie du 4 au 5 janv. 2027, 2 jours.'], $this->org->notifications('chef'));

        $this->org->decide('rh2', $request->id);
        self::assertSame(22.0, $this->org->balance('agent'), "L'arrêt maladie ne réduit pas le solde annuel.");
    }

    public function testVacantLevelIsSkippedAndLogged(): void
    {
        $request = $this->org->submit('isole', ['type' => 'annuel', 'debut' => '2027-01-18', 'fin' => '2027-01-19']);

        self::assertSame([Role::ChefDepartement, Role::Rh], $request->chain);
        self::assertSame(['demande_soumise', 'niveau_vacant'], $this->org->audit($request->id));
        self::assertCount(1, $this->org->notifications('cheffe'));
    }

    public function testHrRequestsGoToTheDirectorAndTheDirectorsToHr(): void
    {
        $hr = $this->org->submit('rh', ['type' => 'annuel', 'debut' => '2027-01-18', 'fin' => '2027-01-19']);
        $director = $this->org->submit('directeur', ['type' => 'annuel', 'debut' => '2027-01-18', 'fin' => '2027-01-19']);
        $head = $this->org->submit('chef', ['type' => 'annuel', 'debut' => '2027-01-18', 'fin' => '2027-01-19']);

        self::assertSame([Role::Directeur], $hr->chain);
        self::assertSame([Role::Rh], $director->chain);
        self::assertSame([Role::ChefDepartement, Role::Rh], $head->chain, 'Un chef de service ne valide pas sa propre demande.');

        try {
            $this->org->decide('rh2', $hr->id);
            self::fail('Un collègue RH ne valide pas la demande d\'un agent RH.');
        } catch (HttpError $e) {
            self::assertSame(403, $e->status);
        }
    }

    public function testCancellingAnApprovedLeaveBeforeItStartsCreditsTheDaysBack(): void
    {
        $request = $this->org->submit('rh', ['type' => 'annuel', 'debut' => '2027-01-18', 'fin' => '2027-01-22']);
        $this->org->decide('directeur', $request->id);
        self::assertSame(17.0, $this->org->balance('rh'));

        $cancelled = $this->org->app->leaveService()->cancel($this->org->user('rh'), $request->id);

        self::assertSame(Status::Annulee, $cancelled->status);
        self::assertSame(22.0, $this->org->balance('rh'));
        self::assertStringContainsString('a annulé un congé approuvé', implode("\n", $this->org->notifications('rh2')));
    }

    public function testAStartedLeaveCannotBeCancelledByTheAgent(): void
    {
        $request = $this->org->submit('rh', ['type' => 'annuel', 'debut' => '2027-01-05', 'fin' => '2027-01-06']);
        $this->org->decide('directeur', $request->id);
        $this->org->clock->set($this->org->clock->now()->modify('+1 day'));

        $this->expectException(ValidationFailed::class);
        $this->org->app->leaveService()->cancel($this->org->user('rh'), $request->id);
    }

    public function testOnlyTheRequesterOrHrCanCancel(): void
    {
        $request = $this->org->submit('agent', ['type' => 'annuel', 'debut' => '2027-01-18', 'fin' => '2027-01-19']);

        try {
            $this->org->app->leaveService()->cancel($this->org->user('chef'), $request->id);
            self::fail('Le chef de service ne peut pas annuler la demande d\'un agent.');
        } catch (HttpError $e) {
            self::assertSame(403, $e->status);
        }
        $cancelled = $this->org->app->leaveService()->cancel($this->org->user('agent'), $request->id);
        self::assertSame(Status::Annulee, $cancelled->status);
        self::assertSame(22.0, $this->org->balance('agent'));
    }

    public function testFinalApprovalRechecksTheBalance(): void
    {
        $request = $this->org->submit('agent', ['type' => 'annuel', 'debut' => '2027-01-18', 'fin' => '2027-01-22']);
        $this->org->decide('chef', $request->id);
        $this->org->decide('cheffe', $request->id);
        $this->org->app->hr()->adjustBalance($this->org->user('rh'), $this->org->id('agent'), 'annuel', -19, 'Régularisation de test');

        try {
            $this->org->decide('rh', $request->id);
            self::fail("L'approbation doit vérifier le solde au moment de la décision.");
        } catch (ValidationFailed $e) {
            self::assertSame(["Solde insuffisant au moment de l'approbation : 5 jours demandés, 3 au relevé."], $e->errors);
        }
        self::assertSame(Status::EnAttente, $this->org->app->leaves()->find($request->id)?->status);
    }

    public function testTransitionsAreGuardedAgainstStaleStages(): void
    {
        $request = $this->org->submit('agent', ['type' => 'annuel', 'debut' => '2027-01-18', 'fin' => '2027-01-19']);
        $leaves = $this->org->app->leaves();

        // Deux décisions concurrentes : la seconde part d'un niveau déjà dépassé.
        self::assertTrue($leaves->transition($request->id, Role::ChefService, Status::EnAttente, Role::ChefDepartement, $this->org->clock->now(), false));
        self::assertFalse($leaves->transition($request->id, Role::ChefService, Status::Rejetee, null, $this->org->clock->now(), true));
        self::assertSame(Role::ChefDepartement, $leaves->find($request->id)?->stage);
    }
}
