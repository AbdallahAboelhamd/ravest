<?php

namespace App\Contracts;

use App\Support\Money;

interface LoyaltyPointsService
{
    public function balance(int $userId): int;

    /** 100 points = 1 SAR. Returns the possible discount (capped by $maxDiscount). */
    public function previewRedemption(int $userId, int $points, Money $maxDiscount): Money;

    /** Reserve points for an order (idempotent per order). */
    public function reserve(int $userId, int $orderId, int $points): Money;

    /** Return points on cancellation. */
    public function release(int $orderId): void;
}
