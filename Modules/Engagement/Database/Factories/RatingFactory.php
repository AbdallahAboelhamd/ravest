<?php

namespace Modules\Engagement\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Engagement\Enums\RatingsRaterType;
use Modules\Engagement\Enums\RatingsTargetType;
use Modules\Engagement\Models\Rating;

/**
 * @extends Factory<Rating>
 */
class RatingFactory extends Factory
{
    public function definition(): array
    {
        return [
            'rater_type' => RatingsRaterType::Customer,
            'target_type' => RatingsTargetType::Laundry,
            'target_id' => fake()->numberBetween(1, 1000000),
            'score' => fake()->numberBetween(1, 5),
            'comment' => fake()->optional()->sentence(),
        ];
    }
}
