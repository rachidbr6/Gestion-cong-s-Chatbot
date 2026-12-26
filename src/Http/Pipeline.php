<?php

declare(strict_types=1);

namespace Conges\Http;

use Conges\Domain\LeaveRequest;
use Conges\Domain\Role;
use Conges\Domain\Status;
use Conges\Domain\User;
use Conges\Leave\ApprovalRouter;

/**
 * Étapes du circuit d'une demande pour l'affichage : dépôt, niveaux sautés,
 * chaque niveau de validation (fait, en cours, à venir, rejeté), annulation.
 */
final class Pipeline
{
    /**
     * @param list<array<string, mixed>> $history journal de la demande (AuditLog::forRequest)
     * @return list<array{label: string, who: string, state: string, at: ?string, comment: ?string}>
     *         state : done, current, todo, rejected, skipped, cancelled, void
     */
    public static function steps(LeaveRequest $request, User $requester, array $history, ?ApprovalRouter $router = null): array
    {
        $steps = [[
            'label' => 'Dépôt',
            'who' => $requester->fullName(),
            'state' => 'done',
            'at' => $request->createdAt->format('Y-m-d H:i:s'),
            'comment' => null,
        ]];
        foreach ($history as $event) {
            if ($event['action'] === 'niveau_vacant') {
                $role = Role::tryFrom((string) $event['stage']);
                $steps[] = [
                    'label' => $role === null ? 'Niveau' : self::capitalize($role->stageLabel()),
                    'who' => 'Poste vacant',
                    'state' => 'skipped',
                    'at' => null,
                    'comment' => 'Niveau sauté',
                ];
            }
        }
        $current = $request->stageIndex();
        foreach ($request->chain as $position => $level) {
            $decision = null;
            foreach ($history as $event) {
                if (in_array($event['action'], ['niveau_valide', 'demande_approuvee', 'demande_rejetee'], true) && $event['stage'] === $level->value) {
                    $decision = $event;
                }
            }
            if ($decision !== null) {
                $steps[] = [
                    'label' => self::capitalize($level->stageLabel()),
                    'who' => trim(((string) ($decision['first_name'] ?? '')) . ' ' . ((string) ($decision['last_name'] ?? ''))),
                    'state' => $decision['action'] === 'demande_rejetee' ? 'rejected' : 'done',
                    'at' => (string) $decision['created_at'],
                    'comment' => is_string($decision['comment'] ?? null) ? $decision['comment'] : null,
                ];
                continue;
            }
            $names = $router === null ? [] : array_map(static fn (User $u): string => $u->fullName(), $router->approversFor($requester, $level));
            $steps[] = [
                'label' => self::capitalize($level->stageLabel()),
                'who' => $router === null ? '' : ($names === [] ? 'Poste vacant' : implode(' ou ', $names)),
                'state' => match (true) {
                    $request->status === Status::EnAttente && $current === $position => 'current',
                    $request->status === Status::EnAttente => 'todo',
                    default => 'void',
                },
                'at' => null,
                'comment' => null,
            ];
        }
        if ($request->status === Status::Annulee) {
            foreach ($history as $event) {
                if ($event['action'] === 'demande_annulee') {
                    $steps[] = [
                        'label' => 'Annulation',
                        'who' => trim(((string) ($event['first_name'] ?? '')) . ' ' . ((string) ($event['last_name'] ?? ''))),
                        'state' => 'cancelled',
                        'at' => (string) $event['created_at'],
                        'comment' => is_string($event['comment'] ?? null) ? $event['comment'] : null,
                    ];
                }
            }
        }

        return $steps;
    }

    private static function capitalize(string $text): string
    {
        return mb_strtoupper(mb_substr($text, 0, 1)) . mb_substr($text, 1);
    }
}
