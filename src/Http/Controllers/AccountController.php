<?php

declare(strict_types=1);

namespace Conges\Http\Controllers;

use Conges\Http\Context;
use Conges\Http\Response;

final class AccountController
{
    /** @param array<string, string> $params */
    public function show(Context $c, array $params): Response
    {
        $user = $c->user();

        return $c->render('account', [
            'title' => 'Mon compte',
            'active' => 'compte',
            'serviceName' => $c->app->org()->serviceName($user->serviceId),
            'minLength' => $c->app->config->int('security.password_min_length', 10),
        ]);
    }

    /** @param array<string, string> $params */
    public function updatePassword(Context $c, array $params): Response
    {
        $user = $c->user();
        $current = $c->request->input('actuel');
        $new = $c->request->input('nouveau');
        $min = $c->app->config->int('security.password_min_length', 10);
        $credentials = $c->app->users()->credentials($user->email);
        $errors = [];
        if ($credentials === null || !password_verify($current, $credentials['hash'])) {
            $errors[] = 'Le mot de passe actuel est incorrect.';
        }
        if (mb_strlen($new) < $min) {
            $errors[] = sprintf('Le nouveau mot de passe doit contenir au moins %d caractères.', $min);
        } elseif ($new !== $c->request->input('confirmation')) {
            $errors[] = 'La confirmation ne correspond pas au nouveau mot de passe.';
        } elseif ($new === $current) {
            $errors[] = 'Choisissez un mot de passe différent de l\'actuel.';
        }
        if ($errors !== []) {
            $c->flash->errors($errors);

            return $c->redirect('/mon-compte');
        }
        $c->app->users()->update($user->id, ['password_hash' => password_hash($new, PASSWORD_DEFAULT)]);
        $c->session->regenerate();
        $c->flash->success('Mot de passe modifié.');

        return $c->redirect('/mon-compte');
    }
}
