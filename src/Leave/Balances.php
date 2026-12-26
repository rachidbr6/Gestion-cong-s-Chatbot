<?php

declare(strict_types=1);

namespace Conges\Leave;

use Conges\Repository\LeaveRepository;
use Conges\Repository\LedgerRepository;

/** Soldes d'un agent : acquis (relevé), engagé (demandes en attente), disponible. */
final class Balances
{
    public function __construct(
        private readonly LedgerRepository $ledger,
        private readonly LeaveRepository $leaves,
    ) {
    }

    /** @return array{balance: float, engaged: float, available: float} */
    public function of(int $userId, string $kind): array
    {
        $balance = $this->ledger->balance($userId, $kind);
        $engaged = (float) $this->leaves->pendingDays($userId, $kind);

        return ['balance' => $balance, 'engaged' => $engaged, 'available' => $balance - $engaged];
    }
}
