<?php

namespace App\Contracts;

final readonly class GatewayRefund
{
    public function __construct(
        public string $gatewayRef,
        public string $status,
    ) {}
}
