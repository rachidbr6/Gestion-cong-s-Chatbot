<?php

declare(strict_types=1);

namespace Conges\Tests\Http;

use Conges\Domain\Role;
use Conges\Http\ArraySession;
use Conges\Http\Csrf;
use Conges\Http\Kernel;
use Conges\Http\Request;
use Conges\Http\Response;
use Conges\Tests\Support\TestOrg;
use PHPUnit\Framework\TestCase;

final class KernelTest extends TestCase
{
    private TestOrg $org;
    private Kernel $kernel;

    protected function setUp(): void
    {
        $this->org = new TestOrg();
        $this->kernel = new Kernel($this->org->app);
    }

    /** @param array<string, string> $query */
    private function get(string $path, ArraySession $session, array $query = []): Response
    {
        return $this->kernel->handle(new Request('GET', $path, $query), $session);
    }

    /**
     * @param array<string, mixed> $body
     * @param array<string, string> $headers
     */
    private function post(string $path, array $body, ArraySession $session, array $headers = []): Response
    {
        $token = (new Csrf($session))->token();
        if ($headers === []) {
            $body['_csrf'] = $token;
        } else {
            $headers['x-csrf-token'] = $token;
        }

        return $this->kernel->handle(new Request('POST', $path, [], $body, $headers), $session);
    }

    private function login(string $key, string $password = TestOrg::PASSWORD): ArraySession
    {
        $session = new ArraySession();
        $this->post('/connexion', ['email' => $key . '@ramsa.test', 'mot_de_passe' => $password], $session);

        return $session;
    }

    /** @return array<string, mixed> */
    private function json(Response $response): array
    {
        $data = json_decode($response->body, true, 32, JSON_THROW_ON_ERROR);
        self::assertIsArray($data);

        return $data;
    }

    public function testPagesRequireASignedInUser(): void
    {
        $response = $this->get('/tableau-de-bord', new ArraySession());

        self::assertSame(303, $response->status);
        self::assertSame('/connexion', $response->headers['Location']);
    }

    public function testLoginRegeneratesTheSessionAndRotatesTheToken(): void
    {
        $session = new ArraySession();
        $before = (new Csrf($session))->token();
        $response = $this->post('/connexion', ['email' => 'AGENT@ramsa.test ', 'mot_de_passe' => TestOrg::PASSWORD], $session);

        self::assertSame(303, $response->status);
        self::assertSame('/tableau-de-bord', $response->headers['Location']);
        self::assertSame(1, $session->regenerations);
        self::assertNotSame($before, (new Csrf($session))->token());
        self::assertSame(200, $this->get('/tableau-de-bord', $session)->status);
    }

    public function testApproversWithPendingWorkLandOnTheirQueue(): void
    {
        $this->org->submit('agent', ['type' => 'annuel', 'debut' => '2027-01-18', 'fin' => '2027-01-19']);
        $session = new ArraySession();
        $response = $this->post('/connexion', ['email' => 'chef@ramsa.test', 'mot_de_passe' => TestOrg::PASSWORD], $session);

        self::assertSame('/validations', $response->headers['Location']);
    }

    public function testFailedLoginsLookTheSameForUnknownAccounts(): void
    {
        $known = $this->post('/connexion', ['email' => 'agent@ramsa.test', 'mot_de_passe' => 'mauvais'], new ArraySession());
        $unknown = $this->post('/connexion', ['email' => 'personne@ramsa.test', 'mot_de_passe' => 'mauvais'], new ArraySession());

        self::assertSame(422, $known->status);
        self::assertSame(422, $unknown->status);
        self::assertStringContainsString('E-mail ou mot de passe incorrect.', $known->body);
        self::assertStringContainsString('E-mail ou mot de passe incorrect.', $unknown->body);
        self::assertSame(1, (int) $this->org->app->db()->value("SELECT COUNT(*) FROM audit_log WHERE action = 'connexion_refusee'"));
    }

    public function testLoginIsThrottledAfterRepeatedFailures(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->login('agent', 'mauvais-' . $i);
        }
        $session = $this->login('agent');

        self::assertNull($session->get('user_id'));
        self::assertSame(303, $this->get('/tableau-de-bord', $session)->status);
        $this->org->clock->advance('+16 minutes');
        self::assertNotNull($this->login('agent')->get('user_id'), 'Le blocage expire après la fenêtre de 15 minutes.');
    }

    public function testPostsWithoutAValidTokenAreRejected(): void
    {
        $session = $this->login('agent');
        $response = $this->kernel->handle(new Request('POST', '/demandes', [], ['type' => 'annuel', 'debut' => '2027-01-18', 'fin' => '2027-01-19']), $session);

        self::assertSame(419, $response->status);
        self::assertSame(0, $this->org->count('leave_requests'));
    }

    public function testEveryResponseCarriesTheSecurityHeaders(): void
    {
        $response = $this->get('/connexion', new ArraySession());

        self::assertStringContainsString("script-src 'self'", $response->headers['Content-Security-Policy']);
        self::assertStringContainsString("frame-ancestors 'none'", $response->headers['Content-Security-Policy']);
        self::assertSame('nosniff', $response->headers['X-Content-Type-Options']);
        self::assertSame('DENY', $response->headers['X-Frame-Options']);
        self::assertSame('no-store', $response->headers['Cache-Control']);
        self::assertArrayNotHasKey('Strict-Transport-Security', $response->headers);

        $secure = $this->kernel->handle(new Request('GET', '/connexion', secure: true), new ArraySession());
        self::assertArrayHasKey('Strict-Transport-Security', $secure->headers);
    }

    public function testTemplatesNeverUseInlineStylesOrScripts(): void
    {
        $session = $this->login('rh');
        foreach (['/tableau-de-bord', '/calendrier', '/rh/statistiques', '/rh/personnel', '/rh/jours-feries', '/rh/journal', '/mon-compte'] as $path) {
            $html = $this->get($path, $session)->body;
            self::assertDoesNotMatchRegularExpression('/\sstyle=|<script(?![^>]*\ssrc=)|\son[a-z]+=/i', $html, "Contenu en ligne trouvé sur $path (bloqué par la CSP).");
        }
    }

    public function testRequestsAreOnlyVisibleToTheirAudience(): void
    {
        $request = $this->org->submit('agent', ['type' => 'annuel', 'debut' => '2027-01-18', 'fin' => '2027-01-19']);
        $path = '/demandes/' . $request->id;

        self::assertSame(404, $this->get($path, $this->login('collegue'))->status, 'Un collègue ne voit pas la demande.');
        self::assertSame(404, $this->get($path, $this->login('isole'))->status);
        self::assertSame(200, $this->get($path, $this->login('agent'))->status);
        self::assertSame(200, $this->get($path, $this->login('chef'))->status);
        self::assertSame(200, $this->get($path, $this->login('rh'))->status);
        self::assertSame(403, $this->get('/validations', $this->login('agent'))->status);
        self::assertSame(403, $this->get('/rh/personnel', $this->login('chef'))->status);
    }

    public function testCalendarHidesTheTypeOfColleaguesAbsences(): void
    {
        $sick = $this->org->submit('collegue', ['type' => 'maladie', 'debut' => '2027-01-04', 'fin' => '2027-01-05']);
        $this->org->decide('rh', $sick->id);

        $forAgent = $this->get('/calendrier', $this->login('agent'), ['mois' => '2027-01'])->body;
        $forChef = $this->get('/calendrier', $this->login('chef'), ['mois' => '2027-01'])->body;

        self::assertStringNotContainsString('Maladie', $this->absenceRow($forAgent, 'Collegue Test'));
        self::assertStringContainsString('Absence', $this->absenceRow($forAgent, 'Collegue Test'));
        self::assertStringContainsString('Maladie', $this->absenceRow($forChef, 'Collegue Test'));
    }

    private function absenceRow(string $html, string $name): string
    {
        $start = strpos($html, $name);
        self::assertNotFalse($start, "$name absent du calendrier.");
        $end = strpos($html, '</tr>', $start);

        return substr($html, $start, ($end === false ? strlen($html) : $end) - $start);
    }

    public function testSubmittingAndDecidingThroughTheForms(): void
    {
        $agent = $this->login('agent');
        $response = $this->post('/demandes', ['type' => 'annuel', 'debut' => '2027-01-18', 'fin' => '2027-01-22', 'motif' => 'Voyage'], $agent);
        self::assertSame(303, $response->status);
        self::assertMatchesRegularExpression('~^/demandes/\d+$~', $response->headers['Location']);
        $id = (int) substr($response->headers['Location'], strlen('/demandes/'));

        $chef = $this->login('chef');
        $refused = $this->post("/demandes/$id/decision", ['decision' => 'rejeter', 'commentaire' => ''], $chef);
        self::assertSame("/demandes/$id#decision", $refused->headers['Location']);
        $this->post("/demandes/$id/decision", ['decision' => 'valider'], $chef);

        self::assertSame(Role::ChefDepartement, $this->org->app->leaves()->find($id)?->stage);
    }

    public function testInvalidFormKeepsTheInputAndExplainsTheProblem(): void
    {
        $agent = $this->login('agent');
        $response = $this->post('/demandes', ['type' => 'annuel', 'debut' => '2027-01-18', 'fin' => '2027-02-26', 'motif' => 'Long voyage'], $agent);

        self::assertSame('/tableau-de-bord#nouvelle-demande', $response->headers['Location']);
        $page = $this->get('/tableau-de-bord', $agent)->body;
        self::assertStringContainsString('Solde insuffisant', $page);
        self::assertStringContainsString('>Long voyage</textarea>', $page);
        self::assertSame(0, $this->org->count('leave_requests'));
    }

    public function testPreviewApiCountsTheDays(): void
    {
        $response = $this->post('/api/apercu', ['type' => 'annuel', 'debut' => '2027-01-11', 'fin' => '2027-01-15'], $this->login('agent'), ['content-type' => 'application/json', 'accept' => 'application/json']);
        $data = $this->json($response);

        self::assertSame(200, $response->status);
        self::assertSame(3, $data['days']);
        self::assertSame('jours ouvrés', $data['unit']);
        self::assertEquals(19, $data['after'], 'JSON ne distingue pas 19 de 19.0.');
        self::assertSame(['chef de service', 'chef de département', 'service des ressources humaines'], array_column($data['circuit'], 'label'));
    }

    public function testAssistantApiAnswersAndRefusesLongQuestions(): void
    {
        $session = $this->login('agent');
        $before = $this->org->count('audit_log');
        $answer = $this->json($this->post('/api/assistant', ['question' => 'combien de jours il me reste ?'], $session, ['content-type' => 'application/json']));

        self::assertSame('solde', $answer['intent']);
        self::assertStringContainsString('22 jours', implode(' ', $answer['paragraphs']));
        self::assertSame($before, $this->org->count('audit_log'), "Les questions posées à l'assistant ne sont pas enregistrées.");

        $long = $this->post('/api/assistant', ['question' => str_repeat('a', 301)], $session, ['content-type' => 'application/json']);
        self::assertSame(422, $long->status);
    }

    public function testUnknownPagesAndMethods(): void
    {
        $session = $this->login('agent');

        self::assertSame(404, $this->get('/nulle-part', $session)->status);
        self::assertSame(405, $this->get('/deconnexion', $session)->status);
    }
}
