<?php

namespace App\Contracts;

use App\Support\Money;

interface SettlementService
{
    /**
     * Idempotent: creates the order_settlements cash-flow record in one transaction.
     * Cash model v0.2 — records platform_fee_collected + cash milestones
     * (cash_amount_due / cash_collected / cash_handed_to_laundry / trip fees).
     * Does NOT distribute money to wallets — order money moves physically in cash.
     */
    public function settle(int $orderId): int;

    /** Reversal record (never edits old rows). Reverses platform-fee wallet entries
     *  only; cash-side discrepancies are documented, not settled by the platform. */
    public function reverse(int $orderId, string $reason, ?Money $amount = null): void;
}
