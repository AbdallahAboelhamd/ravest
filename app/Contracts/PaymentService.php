<?php

namespace App\Contracts;

use App\Enums\RefundReason;
use App\Support\Money;

interface PaymentService
{
    /**
     * Charge the platform fee ONLY (orders.platform_fee — admin-configured via
     * `platform.fee` setting). Called after order commit while status = pending_payment.
     * The order's cash amount (laundry price + trip fees) is NEVER charged here —
     * it is paid in cash to the driver.
     */
    public function initiateCharge(int $orderId): PaymentIntent;

    /** Refund of the platform fee (full or partial, e.g. cancel before driver pickup).
     *  Runs via queued job; result arrives as RefundIssued event. */
    public function refund(int $orderId, Money $amount, RefundReason $reason, ?int $complaintId = null): void;
}
