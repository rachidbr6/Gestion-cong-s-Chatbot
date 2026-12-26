<?php

declare(strict_types=1);

use Conges\App;
use Conges\Http\Kernel;
use Conges\Http\NativeSession;
use Conges\Http\Request;

// Serveur intégré de PHP : les fichiers statiques sont servis tels quels.
if (PHP_SAPI === 'cli-server') {
    $path = parse_url(is_string($_SERVER['REQUEST_URI'] ?? null) ? $_SERVER['REQUEST_URI'] : '/', PHP_URL_PATH);
    if (is_string($path) && $path !== '/' && is_file(__DIR__ . $path) && !str_ends_with($path, '.php')) {
        return false;
    }
}

require dirname(__DIR__) . '/src/bootstrap.php';

$app = App::fromRoot(dirname(__DIR__));
$request = Request::fromGlobals($app->basePath());

if (!$app->db()->hasSchema()) {
    http_response_code(503);
    header('Content-Type: text/plain; charset=utf-8');
    echo "La base de données n'est pas initialisée.\n\nLancez : php bin/setup.php --seed (données de démonstration)\nou      : php bin/setup.php (base vide)\n";

    return;
}

$session = new NativeSession(
    $app->config->string('security.session_name', 'conges_session'),
    $request->secure,
    $app->basePath() === '' ? '/' : $app->basePath() . '/',
);

(new Kernel($app))->handle($request, $session)->send();
