<?php

namespace App\Contracts;

use App\Support\Money;

final readonly class ChargeRequest
{
    public function __construct(
        public int $paymentId,
        public Money $amount,
        public string $description,
        public array $metadata = [],
    ) {}
}
