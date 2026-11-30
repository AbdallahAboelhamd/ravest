<?php

namespace App\Contracts;

use App\Support\Money;

interface SettlementService
{
    /** Idempotent: creates order_settlements + wallet ledger entries in one transaction. */
    public function settle(int $orderId): int;

    /** Reversal entries (never edits old rows). Allows negative balance, deducted from next payout. */
    public function reverse(int $orderId, string $reason, ?Money $amount = null): void;
}
