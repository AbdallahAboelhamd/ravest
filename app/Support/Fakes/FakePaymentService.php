<?php

namespace App\Support\Fakes;

use App\Contracts\PaymentIntent;
use App\Contracts\PaymentService;
use App\Enums\RefundReason;
use App\Support\Money;

class FakePaymentService implements PaymentService
{
    use PendingImplementation;

    public function initiateCharge(int $orderId): PaymentIntent
    {
        $this->pending('Agent Mistral (Billing)');
    }

    public function chargeAdjustment(int $orderId, Money $amount, int $adjustmentId): PaymentIntent
    {
        $this->pending('Agent Mistral (Billing)');
    }

    public function refund(int $orderId, Money $amount, RefundReason $reason, ?int $complaintId = null): void
    {
        $this->pending('Agent Mistral (Billing)');
    }
}
