<?php

namespace Database\Factories;

use App\Enums\RatingsRaterType;
use App\Enums\RatingsTargetType;
use App\Models\Rating;
use Illuminate\Database\Eloquent\Factories\Factory;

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
