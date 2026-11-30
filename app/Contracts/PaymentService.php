<?php

namespace App\Contracts;

use App\Support\Money;

interface PaymentService
{
    /** Open a charge for the full estimated amount. Called after order commit (pending_payment). */
    public function initiateCharge(int $orderId): PaymentIntent;

    /** Price difference after weighing (type = adjustment). */
    public function chargeAdjustment(int $orderId, Money $amount, int $adjustmentId): PaymentIntent;

    /** Refund (full or partial). Runs via queued job; result arrives as RefundIssued event. */
    public function refund(int $orderId, Money $amount, RefundReason $reason, ?int $complaintId = null): void;
}
