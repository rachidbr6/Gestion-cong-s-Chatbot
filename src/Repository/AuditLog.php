<?php

declare(strict_types=1);

namespace Conges\Repository;

use Conges\Database\Db;
use Conges\Support\Dates;
use DateTimeImmutable;

/** Journal d'audit : toute action sur une demande, un agent ou le calendrier y laisse une trace. */
final class AuditLog
{
    public const LABELS = [
        'demande_soumise' => 'Demande déposée',
        'niveau_valide' => 'Validée',
        'demande_approuvee' => 'Approuvée',
        'demande_rejetee' => 'Rejetée',
        'demande_annulee' => 'Annulée',
        'niveau_vacant' => 'Niveau sans titulaire',
        'agent_cree' => 'Agent créé',
        'agent_modifie' => 'Agent modifié',
        'solde_ajuste' => 'Solde ajusté',
        'annee_ouverte' => 'Droits annuels crédités',
        'jour_ferie_ajoute' => 'Jour férié ajouté',
        'jour_ferie_confirme' => 'Jour férié confirmé',
        'jour_ferie_supprime' => 'Jour férié supprimé',
        'connexion' => 'Connexion',
        'connexion_refusee' => 'Connexion refusée',
    ];

    public function __construct(private readonly Db $db)
    {
    }

    /** @param array<string, mixed>|null $data */
    public function record(
        string $action,
        DateTimeImmutable $at,
        ?int $actorId,
        ?int $requestId = null,
        ?int $targetUserId = null,
        ?string $stage = null,
        ?string $comment = null,
        ?array $data = null,
    ): void {
        $this->db->insert('audit_log', [
            'created_at' => Dates::stamp($at),
            'actor_id' => $actorId,
            'action' => $action,
            'request_id' => $requestId,
            'target_user_id' => $targetUserId,
            'stage' => $stage,
            'comment' => $comment,
            'data' => $data === null ? null : json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
        ]);
    }

    /** @return list<array<string, mixed>> historique d'une demande, dans l'ordre chronologique */
    public function forRequest(int $requestId): array
    {
        return $this->db->all(
            'SELECT a.*, u.first_name, u.last_name, u.role AS actor_role
             FROM audit_log a LEFT JOIN users u ON u.id = a.actor_id
             WHERE a.request_id = ? ORDER BY a.created_at, a.id',
            [$requestId],
        );
    }

    /**
     * @param array{action?: string, actor?: int} $filters
     * @return list<array<string, mixed>>
     */
    public function recent(int $limit, int $offset = 0, array $filters = []): array
    {
        [$where, $params] = $this->where($filters);

        return $this->db->all(
            'SELECT a.*, u.first_name, u.last_name, t.first_name AS target_first_name, t.last_name AS target_last_name
             FROM audit_log a
             LEFT JOIN users u ON u.id = a.actor_id
             LEFT JOIN users t ON t.id = a.target_user_id' . $where . '
             ORDER BY a.created_at DESC, a.id DESC LIMIT ' . max(1, $limit) . ' OFFSET ' . max(0, $offset),
            $params,
        );
    }

    /** @param array{action?: string, actor?: int} $filters */
    public function count(array $filters = []): int
    {
        [$where, $params] = $this->where($filters);

        return (int) $this->db->value('SELECT COUNT(*) FROM audit_log a' . $where, $params);
    }

    /** @return list<array<string, mixed>> */
    public function decisions(): array
    {
        return $this->db->all(
            "SELECT request_id, action, stage, created_at FROM audit_log
             WHERE request_id IS NOT NULL AND action IN ('demande_soumise', 'niveau_valide', 'demande_approuvee', 'demande_rejetee')
             ORDER BY request_id, created_at, id",
        );
    }

    /**
     * @param array{action?: string, actor?: int} $filters
     * @return array{0: string, 1: list<int|string>}
     */
    private function where(array $filters): array
    {
        $clauses = [];
        $params = [];
        if (isset($filters['action']) && $filters['action'] !== '') {
            $clauses[] = 'a.action = ?';
            $params[] = $filters['action'];
        }
        if (isset($filters['actor'])) {
            $clauses[] = 'a.actor_id = ?';
            $params[] = $filters['actor'];
        }

        return [$clauses === [] ? '' : ' WHERE ' . implode(' AND ', $clauses), $params];
    }
}
