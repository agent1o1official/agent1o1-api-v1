<?php

declare(strict_types=1);

namespace App\Services\Admin\Pricing;

use App\Enums\Billing\BillingInterval;
use App\Exceptions\Admin\AdminRefused;
use App\Models\Billing\Plan;
use App\Services\Billing\Payments\Razorpay\RazorpayClient;
use App\Services\Integrations\Nodes\Cast;
use Stripe\Exception\ApiErrorException;
use Stripe\StripeClient;

/** The one place the pricing manager talks to Stripe and Razorpay; every Stripe create carries an idempotency key, so a retried request can't make a second price. */
final readonly class PricingGateways
{
    public function __construct(private StripeClient $stripe, private RazorpayClient $razorpay) {}

    /**
     * Make the plan's Stripe product.
     *
     * @throws AdminRefused
     */
    public function stripeProduct(Plan $plan): string
    {
        return $this->stripeCall(fn (): string => $this->stripe->products->create(['name' => $plan->name, 'metadata' => ['plan_slug' => $plan->slug]], ['idempotency_key' => "plan-product-{$plan->id}"])->id);
    }

    /**
     * Make a Stripe price: recurring for an interval, one-time for lifetime.
     *
     * The price it replaces is part of the idempotency key, so going back to an
     * earlier amount within a day doesn't return the price retired back then.
     *
     * @throws AdminRefused
     */
    public function stripePrice(string $productId, BillingInterval $interval, int $amountCents, ?string $replaces = null): string
    {
        $params = ['product' => $productId, 'currency' => config()->string('payments.currency'), 'unit_amount' => $amountCents];
        $recurring = match ($interval) {
            BillingInterval::Monthly => ['interval' => 'month', 'interval_count' => 1],
            BillingInterval::Quarterly => ['interval' => 'month', 'interval_count' => 3],
            BillingInterval::Yearly => ['interval' => 'year', 'interval_count' => 1],
            BillingInterval::Lifetime => null,
        };

        if ($recurring !== null) {
            $params['recurring'] = $recurring;
        }

        return $this->stripeCall(fn (): string => $this->stripe->prices->create($params, ['idempotency_key' => "plan-price-{$productId}-{$interval->value}-{$amountCents}".($replaces === null ? '' : "-{$replaces}")])->id);
    }

    /** Stop a Stripe price selling to new buyers; subscriptions on it carry on, which is the grandfathering. */
    public function retireStripePrice(string $priceId): void
    {
        try {
            $this->stripe->prices->update($priceId, ['active' => false]);
        } catch (ApiErrorException $e) {
            report($e);
        }
    }

    /** Make a Razorpay plan for a recurring interval; Razorpay plans can't change, so a new amount is a new plan. */
    public function razorpayPlan(Plan $plan, BillingInterval $interval, int $amountCents): string
    {
        $created = $this->razorpay->post('plans', [
            'period' => $interval === BillingInterval::Yearly ? 'yearly' : 'monthly',
            'interval' => $interval === BillingInterval::Quarterly ? 3 : 1,
            'item' => ['name' => "{$plan->name} ({$interval->label()})", 'amount' => $amountCents, 'currency' => strtoupper(config()->string('payments.currency'))],
            'notes' => ['plan_id' => $plan->id, 'interval' => $interval->value],
        ]);

        return Cast::string($created['id'] ?? '');
    }

    /**
     * Run a Stripe call, turning its failure into a refusal.
     *
     * @param  callable(): string  $call
     *
     * @throws AdminRefused
     */
    private function stripeCall(callable $call): string
    {
        try {
            return $call();
        } catch (ApiErrorException $e) {
            throw new AdminRefused('Stripe refused the change: '.$e->getMessage(), 502);
        }
    }
}
