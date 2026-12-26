<?php

declare(strict_types=1);

namespace Conges\Tests\Unit;

use Conges\Http\ArraySession;
use Conges\Http\Csrf;
use Conges\Http\Request;
use Conges\Http\Router;
use PHPUnit\Framework\TestCase;

final class HttpBasicsTest extends TestCase
{
    public function testRouterMatchesParametersAndReportsMethodErrors(): void
    {
        $router = new Router();
        $router->get('/demandes/{id}', static fn (): string => 'show');
        $router->post('/demandes/{id}/decision', static fn (): string => 'decide');
        $router->post('/rh/jours-feries/{date}/confirmer', static fn (): string => 'confirm');

        $match = $router->match('GET', '/demandes/42');
        self::assertIsArray($match);
        self::assertSame(['id' => '42'], $match[1]);

        self::assertSame(405, $router->match('GET', '/demandes/42/decision'));
        self::assertSame(404, $router->match('GET', '/demandes/abc'));
        self::assertSame(404, $router->match('GET', '/demandes/1234567890'));
        self::assertIsArray($router->match('POST', '/rh/jours-feries/2027-03-10/confirmer'));
        self::assertSame(404, $router->match('POST', '/rh/jours-feries/10-03-2027/confirmer'));
    }

    public function testCsrfTokenIsAcceptedFromFieldOrHeaderOnly(): void
    {
        $session = new ArraySession();
        $csrf = new Csrf($session);
        $token = $csrf->token();

        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $token);
        self::assertSame($token, $csrf->token(), 'Le jeton reste stable pendant la session.');
        self::assertTrue($csrf->valid(new Request('POST', '/demandes', body: ['_csrf' => $token])));
        self::assertTrue($csrf->valid(new Request('POST', '/api/apercu', headers: ['x-csrf-token' => $token])));
        self::assertFalse($csrf->valid(new Request('POST', '/demandes')));
        self::assertFalse($csrf->valid(new Request('POST', '/demandes', body: ['_csrf' => str_repeat('0', 64)])));

        $csrf->rotate();
        self::assertNotSame($token, $csrf->token(), 'Un nouveau jeton est émis après la connexion.');
    }

    public function testPathsAreNormalised(): void
    {
        self::assertSame('/demandes/3', Request::normalizePath('/demandes/3/'));
        self::assertSame('/', Request::normalizePath(''));
    }
}
