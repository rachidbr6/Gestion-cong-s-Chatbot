<?php

declare(strict_types=1);

namespace Conges\Http\Controllers;

use Conges\Domain\LeaveType;
use Conges\Errors\ValidationFailed;
use Conges\Http\Context;
use Conges\Http\Pipeline;
use Conges\Http\Response;
use Conges\Support\Dates;

final class DashboardController
{
    /** @param array<string, string> $params */
    public function show(Context $c, array $params): Response
    {
        $user = $c->user();
        $app = $c->app;
        $today = $app->clock()->today();
        $requests = $app->leaves()->forUser($user->id, 40);
        $histories = [];
        foreach (array_slice($requests, 0, 12) as $request) {
            $histories[$request->id] = Pipeline::steps($request, $user, $app->audit()->forRequest($request->id));
        }
        try {
            $route = $app->router()->chainFor($user, LeaveType::Annuel);
            $circuit = array_map(fn ($level): array => [
                'role' => $level,
                'names' => array_map(static fn ($u): string => $u->fullName(), $app->router()->approversFor($user, $level)),
            ], $route['chain']);
        } catch (ValidationFailed) {
            $circuit = [];
        }
        $old = $c->flash->old();
        $prefill = [
            'type' => is_string($old['type'] ?? null) ? $old['type'] : LeaveType::Annuel->value,
            'debut' => is_string($old['debut'] ?? null) ? $old['debut'] : (Dates::parse($c->request->query('debut')) !== null ? $c->request->query('debut') : ''),
            'fin' => is_string($old['fin'] ?? null) ? $old['fin'] : (Dates::parse($c->request->query('fin')) !== null ? $c->request->query('fin') : ''),
            'evenement' => is_string($old['evenement'] ?? null) ? $old['evenement'] : '',
            'date_evenement' => is_string($old['date_evenement'] ?? null) ? $old['date_evenement'] : '',
            'motif' => is_string($old['motif'] ?? null) ? $old['motif'] : '',
            'certificat' => isset($old['certificat']),
        ];

        return $c->render('dashboard', [
            'title' => 'Tableau de bord',
            'active' => 'dashboard',
            'annual' => $app->balances()->of($user->id, 'annuel'),
            'recovery' => $app->balances()->of($user->id, 'recuperation'),
            'used' => $app->ledger()->usedSince($user->id, 'annuel', $today->modify('first day of january this year')),
            'entitlement' => $app->hr()->entitlement($user),
            'eligibleFrom' => $user->hiredOn->modify('+' . $app->config->int('leave.seniority_months', 6) . ' months'),
            'requests' => $requests,
            'pipelines' => $histories,
            'ledger' => $app->ledger()->entries($user->id, 30),
            'upcoming' => $app->workingDays()->calendar()->upcoming($today, 4),
            'circuit' => $circuit,
            'types' => LeaveType::cases(),
            'familyEvents' => $app->config->array('leave.family_events'),
            'prefill' => $prefill,
            'openForm' => $old !== [] || $c->request->query('debut') !== '',
            'serviceName' => $app->org()->serviceName($user->serviceId),
        ]);
    }

    /** @param array<string, string> $params */
    public function markRead(Context $c, array $params): Response
    {
        $user = $c->user();
        $c->app->notifications()->markAllRead($user->id, $c->app->clock()->now());
        if ($c->request->wantsJson()) {
            return Response::json(['ok' => true]);
        }

        return $c->redirect('/tableau-de-bord');
    }
}
