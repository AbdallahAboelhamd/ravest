<?php

namespace Modules\Orders\Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Catalog\Models\Offer;
use Modules\Orders\Models\OfferRedemption;
use Modules\Orders\Models\Order;

/** @extends Factory<OfferRedemption> */
class OfferRedemptionFactory extends Factory
{
    protected $model = OfferRedemption::class;

    public function definition(): array
    {
        return [
            'offer_id' => Offer::factory(),
            'user_id' => User::factory(),
            'order_id' => Order::factory(),
            'redeemed_at' => now(),
        ];
    }
}
