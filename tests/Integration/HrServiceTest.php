<?php

declare(strict_types=1);

namespace Conges\Tests\Integration;

use Conges\Domain\Role;
use Conges\Errors\HttpError;
use Conges\Errors\ValidationFailed;
use Conges\Leave\LeaveDraft;
use Conges\Tests\Support\TestOrg;
use PHPUnit\Framework\TestCase;

final class HrServiceTest extends TestCase
{
    private TestOrg $org;

    protected function setUp(): void
    {
        $this->org = new TestOrg();
    }

    public function testOpeningAYearCreditsEachActiveAgentOnce(): void
    {
        $hr = $this->org->app->hr();

        self::assertSame(9, $hr->openYear($this->org->user('rh'), 2028));
        self::assertSame(0, $hr->openYear($this->org->user('rh'), 2028), 'Relancer l\'ouverture ne crédite pas deux fois.');
        self::assertSame(44.0, $this->org->balance('agent'));
    }

    public function testOnlyHrManagesStaffAndBalances(): void
    {
        try {
            $this->org->app->hr()->openYear($this->org->user('chef'), 2028);
            self::fail('Un chef de service ne peut pas ouvrir une année.');
        } catch (HttpError $e) {
            self::assertSame(403, $e->status);
        }
        $this->expectException(HttpError::class);
        $this->org->app->hr()->adjustBalance($this->org->user('directeur'), $this->org->id('agent'), 'annuel', 2, 'Cadeau');
    }

    public function testNewAgentReceivesProratedRights(): void
    {
        $this->org->clock->set(new \DateTimeImmutable('2027-07-15 10:00'));
        $id = $this->org->app->hr()->createUser($this->org->user('rh'), [
            'prenom' => 'Nora',
            'nom' => 'Alami',
            'email' => ' Nora.Alami@RAMSA.test ',
            'role' => 'employe',
            'contrat' => 'stagiaire',
            'service' => (string) $this->org->reseaux,
            'embauche' => '2027-07-01',
            'mot_de_passe' => 'provisoire-2027',
        ]);

        $user = $this->org->app->users()->find($id);
        self::assertSame('nora.alami@ramsa.test', $user?->email);
        // 15 jours par an pour un stagiaire, 6 mois restants (juillet inclus).
        self::assertSame(7.5, $this->org->app->ledger()->balance($id, 'annuel'));
        self::assertSame(1, $this->org->app->ledger()->usersWithEntry('annuel', "Droits 2027 (prorata à l'embauche)"));
    }

    public function testInvalidStaffFormsAreRefusedWithEveryReason(): void
    {
        try {
            $this->org->app->hr()->createUser($this->org->user('rh'), [
                'prenom' => 'N',
                'nom' => 'Alami',
                'email' => 'agent@ramsa.test',
                'role' => 'stagiaire',
                'contrat' => 'cdd',
                'embauche' => '',
                'mot_de_passe' => 'court',
            ]);
            self::fail('Le formulaire doit être refusé.');
        } catch (ValidationFailed $e) {
            self::assertContains('Indiquez le prénom et le nom.', $e->errors);
            self::assertContains('Cette adresse e-mail est déjà utilisée.', $e->errors);
            self::assertContains('Choisissez un rôle.', $e->errors);
            self::assertContains('Choisissez un type de contrat.', $e->errors);
            self::assertContains("Indiquez la date d'embauche.", $e->errors);
        }
    }

    public function testChangingPostReleasesThePreviousHeadship(): void
    {
        $chef = $this->org->user('chef');
        $this->org->app->hr()->updateUser($this->org->user('rh'), $chef->id, [
            'prenom' => $chef->firstName,
            'nom' => $chef->lastName,
            'email' => $chef->email,
            'role' => 'employe',
            'contrat' => 'titulaire',
            'service' => (string) $this->org->reseaux,
            'embauche' => $chef->hiredOn->format('Y-m-d'),
            'actif' => '1',
        ]);
        $this->org->app->reset();

        self::assertNull($this->org->app->org()->service($this->org->reseaux)?->headId);
        $chain = $this->org->app->router()->chainFor($this->org->user('agent'), \Conges\Domain\LeaveType::Annuel);
        self::assertSame([Role::ChefDepartement, Role::Rh], $chain['chain']);
        self::assertSame([Role::ChefService], $chain['skipped']);
    }

    public function testBalanceAdjustmentsAreHalfDaysWithAReason(): void
    {
        $hr = $this->org->app->hr();
        $rh = $this->org->user('rh');

        foreach ([[0.3, 'Arrondi'], [2.0, ' '], [0.0, 'Rien']] as [$days, $label]) {
            try {
                $hr->adjustBalance($rh, $this->org->id('agent'), 'annuel', $days, $label);
                self::fail("Ajustement refusé attendu pour $days jour(s).");
            } catch (ValidationFailed) {
                self::addToAssertionCount(1);
            }
        }
        $hr->adjustBalance($rh, $this->org->id('agent'), 'recuperation', 1.5, 'Permanence du 1er janvier');

        self::assertSame(1.5, $this->org->balance('agent', 'recuperation'));
        self::assertSame(1, (int) $this->org->app->db()->value("SELECT COUNT(*) FROM audit_log WHERE action = 'solde_ajuste'"));
    }

    public function testHolidaysEnteredByHrChangeTheCount(): void
    {
        [$draft] = LeaveDraft::fromInput(['type' => 'annuel', 'debut' => '2027-01-18', 'fin' => '2027-01-22']);
        self::assertNotNull($draft);
        $days = fn (): int => $this->org->app->policy()->assess($this->org->user('agent'), $draft)->days;

        self::assertSame(5, $days());
        $this->org->app->hr()->saveHoliday($this->org->user('rh'), '2027-01-20', 'Jour de deuil national', true);
        $this->org->app->reset();
        self::assertSame(4, $days());
        $this->org->app->hr()->deleteHoliday($this->org->user('rh'), '2027-01-20');
        $this->org->app->reset();
        self::assertSame(5, $days());
    }
}
