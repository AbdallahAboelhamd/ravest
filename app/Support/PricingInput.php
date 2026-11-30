<?php

namespace App\Support;

/** Input for OrderPricingService::quote — pure data, no models required. */
final readonly class PricingInput
{
    /**
     * @param  array<int, array{service_id: int, garment_type_id: ?int, quantity: int|float, unit: string, unit_price: string}>  $items
     * @param  array<int, array{laundry_extra_id: int, quantity: int}>  $extras
     */
    public function __construct(
        public int $customerId,
        public int $laundryId,
        public array $items,
        public array $extras = [],
        public ?int $offerId = null,
        public int $pointsToRedeem = 0,
        public string $pickupFee = '0.00',
        public string $deliveryFee = '0.00',
        public string $extraFee = '0.00',
    ) {}
}
