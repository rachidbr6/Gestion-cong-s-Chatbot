<?php

declare(strict_types=1);

namespace Conges\Http\Controllers;

use Conges\Http\Context;
use Conges\Http\Response;

final class AuthController
{
    /** Comptes de démonstration affichés sur la page de connexion (données fictives). */
    public const DEMO_ACCOUNTS = [
        ['email' => 'salma.benali@ramsa.test', 'role' => 'Agent, service Réseaux de distribution'],
        ['email' => 'youssef.amrani@ramsa.test', 'role' => 'Chef du service Réseaux de distribution'],
        ['email' => 'nadia.elfassi@ramsa.test', 'role' => 'Cheffe du département Eau potable'],
        ['email' => 'karima.ouhaddou@ramsa.test', 'role' => 'Ressources humaines'],
        ['email' => 'hassan.tazi@ramsa.test', 'role' => 'Directeur'],
    ];

    public const DEMO_PASSWORD = 'demo2026';

    /** @param array<string, string> $params */
    public function home(Context $c, array $params): Response
    {
        return $c->redirect($c->auth->user() === null ? '/connexion' : '/tableau-de-bord');
    }

    /** @param array<string, string> $params */
    public function showLogin(Context $c, array $params): Response
    {
        if ($c->auth->user() !== null) {
            return $c->redirect('/tableau-de-bord');
        }

        return $c->render('login', [
            'title' => 'Connexion',
            'accounts' => $c->app->config->bool('app.demo') ? self::DEMO_ACCOUNTS : [],
            'demoPassword' => self::DEMO_PASSWORD,
            'email' => '',
            'error' => null,
        ]);
    }

    /** @param array<string, string> $params */
    public function login(Context $c, array $params): Response
    {
        $email = $c->request->input('email');
        $error = $c->auth->attempt($email, $c->request->input('mot_de_passe'), $c->request->ip);
        if ($error !== null) {
            return $c->render('login', [
                'title' => 'Connexion',
                'accounts' => $c->app->config->bool('app.demo') ? self::DEMO_ACCOUNTS : [],
                'demoPassword' => self::DEMO_PASSWORD,
                'email' => $email,
                'error' => $error,
            ], 422);
        }
        $user = $c->user();

        return $c->redirect($user->role->isApprover() && $c->app->router()->queueFor($user, $c->app->leaves()) !== []
            ? '/validations'
            : '/tableau-de-bord');
    }

    /** @param array<string, string> $params */
    public function logout(Context $c, array $params): Response
    {
        $c->auth->logout();

        return $c->redirect('/connexion');
    }
}
