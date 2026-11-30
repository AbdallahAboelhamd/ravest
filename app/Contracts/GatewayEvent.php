<?php

namespace App\Contracts;

use App\Support\Money;

final readonly class GatewayEvent
{
    public function __construct(
        public string $eventId,
        public string $type,
        public ?int $paymentId,
        public ?Money $amount,
        public array $payload = [],
    ) {}
}
