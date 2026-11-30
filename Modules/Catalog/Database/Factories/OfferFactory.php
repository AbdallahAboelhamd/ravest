<?php

namespace Modules\Catalog\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Catalog\Models\Laundry;
use Modules\Catalog\Models\Offer;

/** @extends Factory<Offer> */
class OfferFactory extends Factory
{
    protected $model = Offer::class;

    public function definition(): array
    {
        return [
            'laundry_id' => Laundry::factory(),
            'name_ar' => fake()->words(2, true),
            'name_en' => fake()->words(2, true),
            'discount_type' => 'fixed',
            'value' => 5,
            'starts_at' => now(),
            'ends_at' => now()->addMonth(),
            'usage_limit' => null,
            'used_count' => 0,
            'per_user_limit' => 1,
            'is_active' => true,
        ];
    }
}
