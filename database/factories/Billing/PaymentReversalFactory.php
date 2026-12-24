<?php

declare(strict_types=1);

namespace Database\Factories\Billing;

use App\Enums\Billing\PaymentGateway;
use App\Models\Billing\PaymentReversal;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PaymentReversal>
 */
class PaymentReversalFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'gateway' => PaymentGateway::Stripe,
            'payment_reference' => 'pi_'.fake()->unique()->bothify('????????'),
            'reason' => 'Payment refunded',
            'partial' => false,
        ];
    }
}
