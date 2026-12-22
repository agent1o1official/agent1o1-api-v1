<?php

declare(strict_types=1);

namespace Database\Factories\Billing;

use App\Models\Billing\Plan;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Plan>
 */
class PlanFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->word();

        return [
            'name' => Str::title($name),
            'slug' => Str::slug($name),
            'tier' => 2,
            'price_monthly' => 2900,
            'credits_monthly' => 1000,
            'limits' => [],
            'features' => [],
            'is_public' => true,
        ];
    }

    /** Make it the free plan workspaces fall back to. */
    public function free(): static
    {
        return $this->state(['name' => 'Free', 'slug' => 'free', 'tier' => 1, 'price_monthly' => 0, 'credits_monthly' => 100]);
    }
}
