<?php

declare(strict_types=1);

namespace Conges\Http;

use Conges\App;
use Conges\Errors\HttpError;
use Conges\Errors\ValidationFailed;
use Conges\Http\Controllers\AccountController;
use Conges\Http\Controllers\ApprovalController;
use Conges\Http\Controllers\AssistantController;
use Conges\Http\Controllers\AuthController;
use Conges\Http\Controllers\CalendarController;
use Conges\Http\Controllers\DashboardController;
use Conges\Http\Controllers\HrController;
use Conges\Http\Controllers\LeaveController;
use Throwable;

final class Kernel
{
    private Router $router;

    public function __construct(private readonly App $app)
    {
        $this->router = new Router();
        $auth = new AuthController();
        $dashboard = new DashboardController();
        $leave = new LeaveController();
        $approvals = new ApprovalController();
        $calendar = new CalendarController();
        $hr = new HrController();
        $assistant = new AssistantController();
        $account = new AccountController();

        $r = $this->router;
        $r->get('/', $auth->home(...));
        $r->get('/connexion', $auth->showLogin(...));
        $r->post('/connexion', $auth->login(...));
        $r->post('/deconnexion', $auth->logout(...));

        $r->get('/tableau-de-bord', $dashboard->show(...));
        $r->post('/notifications/lues', $dashboard->markRead(...));
        $r->get('/mon-compte', $account->show(...));
        $r->post('/mon-compte/mot-de-passe', $account->updatePassword(...));

        $r->post('/demandes', $leave->submit(...));
        $r->post('/api/apercu', $leave->preview(...));
        $r->get('/demandes/{id}', $leave->show(...));
        $r->post('/demandes/{id}/annuler', $leave->cancel(...));
        $r->post('/demandes/{id}/decision', $leave->decide(...));

        $r->get('/validations', $approvals->index(...));
        $r->get('/calendrier', $calendar->show(...));

        $r->get('/rh/statistiques', $hr->stats(...));
        $r->get('/rh/personnel', $hr->staff(...));
        $r->post('/rh/personnel', $hr->createUser(...));
        $r->get('/rh/personnel/{id}', $hr->editUser(...));
        $r->post('/rh/personnel/{id}', $hr->updateUser(...));
        $r->post('/rh/personnel/{id}/solde', $hr->adjustBalance(...));
        $r->post('/rh/ouverture-annee', $hr->openYear(...));
        $r->get('/rh/jours-feries', $hr->holidays(...));
        $r->post('/rh/jours-feries', $hr->saveHoliday(...));
        $r->post('/rh/jours-feries/{date}/confirmer', $hr->confirmHoliday(...));
        $r->post('/rh/jours-feries/{date}/supprimer', $hr->deleteHoliday(...));
        $r->get('/rh/journal', $hr->journal(...));

        $r->post('/api/assistant', $assistant->ask(...));
    }

    public function handle(Request $request, Session $session): Response
    {
        $this->app->reset();
        $csrf = new Csrf($session);
        $auth = new Auth($session, $this->app->users(), $this->app->throttle(), $this->app->audit(), $this->app->clock(), $csrf);
        $view = new View($this->app->root . '/templates', $this->app->basePath(), $this->app->root . '/public');
        $context = new Context($this->app, $request, $session, $csrf, $auth, new Flash($session), $view);

        try {
            $match = $this->router->match($request->method, $request->path);
            if (is_int($match)) {
                throw new HttpError($match, $match === 405 ? 'Cette action n\'est pas disponible à cette adresse.' : 'Cette page est introuvable.');
            }
            if ($request->isPost() && !$csrf->valid($request)) {
                throw new HttpError(419, 'La page a expiré : rechargez-la, puis recommencez.');
            }
            [$handler, $params] = $match;
            $response = $handler($context, $params);
            if (!$response instanceof Response) {
                throw new \LogicException('Le contrôleur doit renvoyer une réponse.');
            }
        } catch (HttpError $e) {
            $response = $this->error($context, $e->status, $e->getMessage());
        } catch (ValidationFailed $e) {
            $response = $this->error($context, 422, implode(' ', $e->errors));
        } catch (Throwable $e) {
            error_log('[conges] ' . $e);
            $response = $this->error($context, 500, 'Une erreur interne est survenue. Réessayez ; si le problème persiste, contactez les RH.');
        }

        return $this->secure($response, $request);
    }

    private function error(Context $context, int $status, string $message): Response
    {
        if ($context->request->wantsJson()) {
            return Response::json(['error' => $message], $status);
        }
        if ($status === 401) {
            return $context->redirect('/connexion');
        }
        try {
            return $context->render('error', ['status' => $status, 'message' => $message, 'title' => 'Erreur ' . $status], $status);
        } catch (Throwable) {
            return Response::html('<!doctype html><meta charset="utf-8"><title>Erreur</title><p>' . View::escape($message) . '</p>', $status);
        }
    }

    private function secure(Response $response, Request $request): Response
    {
        $response->withHeader('X-Content-Type-Options', 'nosniff')
            ->withHeader('X-Frame-Options', 'DENY')
            ->withHeader('Referrer-Policy', 'same-origin')
            ->withHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()')
            ->withHeader('Cross-Origin-Opener-Policy', 'same-origin')
            ->withHeader('Content-Security-Policy', "default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; font-src 'self'; connect-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'; object-src 'none'");
        if (!isset($response->headers['Cache-Control'])) {
            $response->withHeader('Cache-Control', 'no-store');
        }
        if ($request->secure) {
            $response->withHeader('Strict-Transport-Security', 'max-age=31536000');
        }

        return $response;
    }
}
