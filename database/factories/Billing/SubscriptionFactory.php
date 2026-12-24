<?php

declare(strict_types=1);

namespace Database\Factories\Billing;

use App\Enums\Billing\BillingInterval;
use App\Enums\Billing\PaymentGateway;
use App\Enums\Billing\SubscriptionStatus;
use App\Models\Billing\Plan;
use App\Models\Billing\Subscription;
use App\Models\Workspaces\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Subscription>
 */
class SubscriptionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'workspace_id' => Workspace::factory(),
            'plan_id' => Plan::factory(),
            'gateway' => PaymentGateway::Stripe,
            'gateway_id' => 'sub_'.Str::random(14),
            'status' => SubscriptionStatus::Active,
            'interval' => BillingInterval::Monthly,
            'current_period_starts_at' => now(),
            'current_period_ends_at' => now()->addMonth(),
        ];
    }
}
