<?php

namespace App\Support;

/** Result of OrderPricingService::quote/recalculateFromActuals. */
final readonly class PricingResult
{
    /**
     * @param  array<int, array<string, mixed>>  $lines
     */
    public function __construct(
        public Money $itemsSubtotal,
        public Money $extrasTotal,
        public Money $pickupFee,
        public Money $deliveryFee,
        public Money $extraFee,
        public Money $offerDiscount,
        public Money $pointsDiscount,
        public Money $vatAmount,
        public Money $total,
        public array $lines = [],
    ) {}
}
