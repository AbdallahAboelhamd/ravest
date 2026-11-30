<?php

namespace App\Contracts;

final readonly class GatewayCharge
{
    public function __construct(
        public string $gatewayRef,
        public string $status,
        public ?string $checkoutUrl = null,
        public ?string $failureReason = null,
    ) {}
}
