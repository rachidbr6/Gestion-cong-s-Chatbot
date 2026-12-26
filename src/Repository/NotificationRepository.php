<?php

declare(strict_types=1);

namespace Conges\Repository;

use Conges\Database\Db;
use Conges\Support\Dates;
use DateTimeImmutable;

final class NotificationRepository
{
    public function __construct(private readonly Db $db)
    {
    }

    public function add(int $userId, string $message, DateTimeImmutable $at, ?int $requestId = null): void
    {
        $this->db->insert('notifications', [
            'user_id' => $userId,
            'message' => mb_substr($message, 0, 300),
            'request_id' => $requestId,
            'created_at' => Dates::stamp($at),
        ]);
    }

    /** @return list<array<string, mixed>> */
    public function latest(int $userId, int $limit = 8): array
    {
        return $this->db->all(
            'SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC, id DESC LIMIT ' . max(1, $limit),
            [$userId],
        );
    }

    public function unreadCount(int $userId): int
    {
        return (int) $this->db->value('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND read_at IS NULL', [$userId]);
    }

    public function markAllRead(int $userId, DateTimeImmutable $at): void
    {
        $this->db->update('notifications', ['read_at' => Dates::stamp($at)], 'user_id = :user AND read_at IS NULL', ['user' => $userId]);
    }
}
