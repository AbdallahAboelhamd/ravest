<?php

namespace App\Support\Fakes;

use App\Contracts\LoyaltyPointsService;
use App\Support\Money;

class FakeLoyaltyPointsService implements LoyaltyPointsService
{
    use PendingImplementation;

    public function balance(int $userId): int
    {
        $this->pending('Agent Mistral (Engagement)');
    }

    public function previewRedemption(int $userId, int $points, Money $maxDiscount): Money
    {
        $this->pending('Agent Mistral (Engagement)');
    }

    public function reserve(int $userId, int $orderId, int $points): Money
    {
        $this->pending('Agent Mistral (Engagement)');
    }

    public function release(int $orderId): void
    {
        $this->pending('Agent Mistral (Engagement)');
    }
}
