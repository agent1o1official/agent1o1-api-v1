<?php

declare(strict_types=1);

namespace Database\Factories\Billing;

use App\Models\Billing\ReferralVisit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ReferralVisit>
 */
class ReferralVisitFactory extends Factory
{
    /**
     * Define the model's default state; give it a referral_code_id.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'visitor_id' => fake()->uuid(),
            'landing_url' => fake()->url(),
            'utm_source' => 'newsletter',
        ];
    }
}
