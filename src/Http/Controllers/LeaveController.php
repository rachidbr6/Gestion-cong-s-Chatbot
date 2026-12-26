<?php

declare(strict_types=1);

namespace Conges\Http\Controllers;

use Conges\Domain\LeaveRequest;
use Conges\Domain\Role;
use Conges\Domain\Status;
use Conges\Domain\User;
use Conges\Errors\HttpError;
use Conges\Errors\ValidationFailed;
use Conges\Http\Context;
use Conges\Http\Pipeline;
use Conges\Http\Response;
use Conges\Leave\LeaveDraft;

final class LeaveController
{
    private const FIELDS = ['type', 'debut', 'fin', 'evenement', 'date_evenement', 'motif', 'certificat'];

    /** @param array<string, string> $params */
    public function submit(Context $c, array $params): Response
    {
        $user = $c->user();
        $input = array_intersect_key($c->request->body, array_flip(self::FIELDS));
        [$draft, $errors] = LeaveDraft::fromInput($input);
        try {
            if ($draft === null) {
                throw new ValidationFailed($errors);
            }
            $request = $c->app->leaveService()->submit($user, $draft);
        } catch (ValidationFailed $e) {
            $c->flash->errors($e->errors);
            $c->flash->set('old', $input);

            return $c->redirect('/tableau-de-bord#nouvelle-demande');
        }
        $c->flash->success(sprintf(
            'Demande envoyée : %s %s. Elle attend la décision du %s.',
            mb_strtolower($request->type->label()),
            $request->period(),
            ($request->stage ?? Role::Rh)->stageLabel(),
        ));

        return $c->redirect('/demandes/' . $request->id);
    }

    /**
     * Aperçu en direct du formulaire : jours décomptés, solde après, erreurs, circuit.
     *
     * @param array<string, string> $params
     */
    public function preview(Context $c, array $params): Response
    {
        $user = $c->user();
        [$draft, $errors] = LeaveDraft::fromInput(array_intersect_key($c->request->body, array_flip(self::FIELDS)));
        if ($draft === null) {
            return Response::json(['ok' => false, 'errors' => $errors, 'incomplete' => true]);
        }
        $assessment = $c->app->leaveService()->preview($user, $draft);
        $data = $assessment->toArray();
        try {
            $chain = $c->app->router()->chainFor($user, $draft->type);
            $data['circuit'] = array_map(fn (Role $level): array => [
                'label' => $level->stageLabel(),
                'names' => array_map(static fn (User $u): string => $u->fullName(), $c->app->router()->approversFor($user, $level)),
            ], $chain['chain']);
            $data['skipped'] = array_map(static fn (Role $r): string => $r->stageLabel(), $chain['skipped']);
        } catch (ValidationFailed $e) {
            $data['circuit'] = [];
            $data['errors'] = [...$data['errors'], ...$e->errors];
            $data['ok'] = false;
        }

        return Response::json($data);
    }

    /** @param array<string, string> $params */
    public function show(Context $c, array $params): Response
    {
        $user = $c->user();
        [$request, $requester] = $this->visible($c, $user, (int) $params['id']);
        $app = $c->app;
        $history = $app->audit()->forRequest($request->id);
        $canAct = $app->router()->canAct($user, $request, $requester);
        $today = $app->clock()->today();
        $canCancel = ($request->userId === $user->id || $user->role === Role::Rh)
            && ($request->isPending() || ($request->status === Status::Approuvee && $request->start > $today));
        $breakdown = $app->workingDays()->breakdown($request->start, $request->end);

        return $c->render('request', [
            'title' => $request->type->label(),
            'active' => $request->userId === $user->id ? 'dashboard' : 'validations',
            'request' => $request,
            'requester' => $requester,
            'serviceName' => $app->org()->serviceName($requester->serviceId),
            'history' => $history,
            'steps' => Pipeline::steps($request, $requester, $history, $app->router()),
            'canAct' => $canAct,
            'canCancel' => $canCancel,
            'coverage' => $user->id !== $requester->id && $user->role->isApprover() && $request->isPending()
                ? $app->coverage()->check($request, $requester)
                : null,
            'breakdown' => $breakdown,
            'balance' => $request->type->debits() !== null ? $app->balances()->of($requester->id, (string) $request->type->debits()) : null,
            'familyEvents' => $app->config->array('leave.family_events'),
        ]);
    }

    /** @param array<string, string> $params */
    public function cancel(Context $c, array $params): Response
    {
        $user = $c->user();
        $id = (int) $params['id'];
        $before = $c->app->leaves()->find($id);
        try {
            $request = $c->app->leaveService()->cancel($user, $id);
            $c->flash->success($before?->status === Status::Approuvee && $request->type->debits() !== null
                ? 'Congé annulé : les jours ont été recrédités au relevé.'
                : 'Demande annulée.');
        } catch (ValidationFailed $e) {
            $c->flash->errors($e->errors);
        }

        return $c->redirect('/demandes/' . $id);
    }

    /** @param array<string, string> $params */
    public function decide(Context $c, array $params): Response
    {
        $user = $c->user();
        $id = (int) $params['id'];
        $decision = $c->request->input('decision');
        $comment = $c->request->input('commentaire');
        try {
            $request = $c->app->leaveService()->decide($user, $id, $decision, $comment);
        } catch (ValidationFailed $e) {
            $c->flash->errors($e->errors);
            $c->flash->set('old', ['commentaire' => $comment]);

            return $c->redirect('/demandes/' . $id . '#decision');
        }
        $requester = $c->app->users()->find($request->userId);
        $name = $requester?->fullName() ?? 'l\'agent';
        $c->flash->success(match (true) {
            $request->status === Status::Rejetee => sprintf('Demande de %s rejetée. Le motif lui a été transmis.', $name),
            $request->status === Status::Approuvee => sprintf('Demande de %s approuvée%s.', $name, $request->type->debits() !== null ? ' : le solde a été débité' : ''),
            default => sprintf('Demande de %s validée et transmise au %s.', $name, ($request->stage ?? Role::Rh)->stageLabel()),
        });

        return $c->redirect($c->request->input('retour') === 'demande' ? '/demandes/' . $id : '/validations');
    }

    /** @return array{0: LeaveRequest, 1: User} */
    private function visible(Context $c, User $user, int $id): array
    {
        $request = $c->app->leaves()->find($id) ?? throw HttpError::notFound('Cette demande est introuvable.');
        $requester = $c->app->users()->find($request->userId) ?? throw HttpError::notFound('Cette demande est introuvable.');
        if ($request->userId === $user->id || $user->role->seesAllStaff()) {
            return [$request, $requester];
        }
        $services = $c->app->org()->visibleServices($user) ?? [];
        if ($user->role->isApprover() && $requester->serviceId !== null && in_array($requester->serviceId, $services, true)) {
            return [$request, $requester];
        }
        if ($c->app->router()->canAct($user, $request, $requester)) {
            return [$request, $requester];
        }

        throw HttpError::notFound('Cette demande est introuvable.');
    }
}
