<?php

namespace App\Contracts;

/** Returned by PaymentService::initiateCharge. */
final readonly class PaymentIntent
{
    public function __construct(
        public int $paymentId,
        public string $checkoutUrl,
        public ?string $gatewayRef = null,
    ) {}
}
