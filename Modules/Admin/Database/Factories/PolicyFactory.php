<?php

namespace Modules\Admin\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Admin\Models\Policy;

/**
 * @extends Factory<Policy>
 */
class PolicyFactory extends Factory
{
    private static int $versionSequence = 0;

    public function definition(): array
    {
        return [
            'slug' => 'terms',
            'title_ar' => 'الشروط والأحكام',
            'title_en' => 'Terms and Conditions',
            'content_ar' => fake()->paragraph(),
            'content_en' => fake()->paragraph(),
            'version' => (string) (++self::$versionSequence),
            'published_at' => now(),
            'effective_from' => now(),
            'is_current' => 1,
        ];
    }

    public function slug(string $slug): static
    {
        return $this->state(fn (array $attributes) => ['slug' => $slug]);
    }

    public function superseded(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_current' => null,
        ]);
    }
}
