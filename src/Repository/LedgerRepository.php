<?php

declare(strict_types=1);

namespace Conges\Repository;

use Conges\Database\Db;
use Conges\Support\Dates;
use DateTimeImmutable;

/**
 * Relevé des soldes : chaque droit acquis (+) et chaque congé pris (−) est une
 * ligne. Le solde est la somme des lignes ; il n'est jamais écrasé.
 */
final class LedgerRepository
{
    public function __construct(private readonly Db $db)
    {
    }

    public function balance(int $userId, string $kind): float
    {
        return (float) $this->db->value(
            'SELECT COALESCE(SUM(days), 0) FROM balance_ledger WHERE user_id = ? AND kind = ?',
            [$userId, $kind],
        );
    }

    public function add(
        int $userId,
        string $kind,
        float $days,
        string $label,
        DateTimeImmutable $at,
        ?int $requestId = null,
        ?int $actorId = null,
    ): void {
        $this->db->insert('balance_ledger', [
            'user_id' => $userId,
            'kind' => $kind,
            'days' => $days,
            'label' => $label,
            'request_id' => $requestId,
            'actor_id' => $actorId,
            'created_at' => Dates::stamp($at),
        ]);
    }

    public function hasEntry(int $userId, string $kind, string $label): bool
    {
        return (int) $this->db->value(
            'SELECT COUNT(*) FROM balance_ledger WHERE user_id = ? AND kind = ? AND label = ?',
            [$userId, $kind, $label],
        ) > 0;
    }

    /** Jours consommés par des demandes depuis une date (débits moins recrédits d'annulation). */
    public function usedSince(int $userId, string $kind, DateTimeImmutable $since): float
    {
        return -(float) $this->db->value(
            'SELECT COALESCE(SUM(days), 0) FROM balance_ledger WHERE user_id = ? AND kind = ? AND request_id IS NOT NULL AND created_at >= ?',
            [$userId, $kind, Dates::stamp($since)],
        );
    }

    /** Nombre d'agents dont le relevé comporte déjà cette ligne (ouverture d'année). */
    public function usersWithEntry(string $kind, string $label): int
    {
        return (int) $this->db->value(
            'SELECT COUNT(DISTINCT user_id) FROM balance_ledger WHERE kind = ? AND label = ?',
            [$kind, $label],
        );
    }

    /** @return list<array<string, mixed>> lignes du relevé, les plus récentes d'abord */
    public function entries(int $userId, int $limit = 50): array
    {
        return $this->db->all(
            'SELECT * FROM balance_ledger WHERE user_id = ? ORDER BY created_at DESC, id DESC LIMIT ' . max(1, $limit),
            [$userId],
        );
    }
}
