<?php

declare(strict_types=1);

namespace Conges\Http\Controllers;

use Conges\Domain\LeaveRequest;
use Conges\Errors\HttpError;
use Conges\Http\Context;
use Conges\Http\Response;

final class ApprovalController
{
    /** @param array<string, string> $params */
    public function index(Context $c, array $params): Response
    {
        $user = $c->user();
        if (!$user->role->isApprover()) {
            throw HttpError::forbidden();
        }
        $app = $c->app;
        $items = [];
        foreach ($app->router()->queueFor($user, $app->leaves()) as $row) {
            $request = LeaveRequest::fromRow($row);
            $requester = $app->users()->find($request->userId);
            if ($requester === null) {
                continue;
            }
            $warnings = [];
            $arrivedAt = $request->createdAt;
            foreach ($app->audit()->forRequest($request->id) as $event) {
                if ($event['action'] === 'demande_soumise' && is_string($event['data'])) {
                    $data = json_decode($event['data'], true);
                    $warnings = is_array($data) && is_array($data['avertissements'] ?? null) ? array_values(array_map('strval', $data['avertissements'])) : [];
                }
                if (in_array($event['action'], ['demande_soumise', 'niveau_valide'], true)) {
                    $arrivedAt = new \DateTimeImmutable((string) $event['created_at']);
                }
            }
            $items[] = [
                'request' => $request,
                'requester' => $requester,
                'service' => $app->org()->serviceName($requester->serviceId),
                'coverage' => $app->coverage()->check($request, $requester),
                'warnings' => $warnings,
                'arrivedAt' => $arrivedAt,
                'balance' => $request->type->debits() !== null ? $app->balances()->of($requester->id, (string) $request->type->debits()) : null,
            ];
        }
        $recent = array_values(array_filter(
            $app->audit()->recent(40, 0, ['actor' => $user->id]),
            static fn (array $row): bool => in_array($row['action'], ['niveau_valide', 'demande_approuvee', 'demande_rejetee'], true),
        ));

        return $c->render('approvals', [
            'title' => 'Validations',
            'active' => 'validations',
            'items' => $items,
            'recent' => array_slice($recent, 0, 8),
            'now' => $app->clock()->now(),
        ]);
    }
}
