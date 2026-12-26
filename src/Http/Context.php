<?php

declare(strict_types=1);

namespace Conges\Http;

use Conges\App;
use Conges\Domain\Role;
use Conges\Domain\User;
use Conges\Errors\HttpError;

/** Ce qu'un contrôleur reçoit pour traiter une requête. */
final class Context
{
    public function __construct(
        public readonly App $app,
        public readonly Request $request,
        public readonly Session $session,
        public readonly Csrf $csrf,
        public readonly Auth $auth,
        public readonly Flash $flash,
        public readonly View $view,
    ) {
    }

    /** Utilisateur connecté, sinon 401 (redirection vers la connexion). */
    public function user(): User
    {
        return $this->auth->user() ?? throw new HttpError(401, 'Connectez-vous pour continuer.');
    }

    public function role(Role ...$roles): User
    {
        $user = $this->user();
        if (!in_array($user->role, $roles, true)) {
            throw HttpError::forbidden();
        }

        return $user;
    }

    /** @param array<string, mixed> $data */
    public function render(string $template, array $data = [], int $status = 200): Response
    {
        $user = $this->auth->user();
        $layout = $user === null ? 'layout-guest' : 'layout';
        $shared = [
            'user' => $user,
            'csrf' => $this->csrf->token(),
            'appName' => $this->app->config->string('app.name', 'Congés'),
            'demo' => $this->app->config->bool('app.demo'),
            'success' => $this->flash->get('success'),
            'errors' => $this->flash->currentErrors(),
            'old' => $this->flash->old(),
            'today' => $this->app->clock()->today(),
            'active' => '',
            'title' => '',
        ];
        if ($user !== null) {
            $shared['queueCount'] = $user->role->isApprover() ? count($this->app->router()->queueFor($user, $this->app->leaves())) : 0;
            $shared['unread'] = $this->app->notifications()->unreadCount($user->id);
            $shared['notifications'] = $this->app->notifications()->latest($user->id, 8);
        }

        return Response::html($this->view->render($template, $data + $shared, $layout), $status);
    }

    public function redirect(string $path): Response
    {
        return Response::redirect($this->view->url($path));
    }
}
