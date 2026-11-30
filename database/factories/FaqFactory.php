<?php

namespace Database\Factories;

use App\Models\Faq;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Faq>
 */
class FaqFactory extends Factory
{
    public function definition(): array
    {
        $question = fake()->sentence();

        return [
            'category' => fake()->randomElement(['orders', 'payment', 'delivery']),
            'question_ar' => $question.'؟',
            'question_en' => $question.'?',
            'answer_ar' => fake()->paragraph(),
            'answer_en' => fake()->paragraph(),
            'sort_order' => 0,
            'is_active' => true,
        ];
    }
}
