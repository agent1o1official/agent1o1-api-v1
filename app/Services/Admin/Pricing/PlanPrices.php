<?php

declare(strict_types=1);

namespace App\Services\Admin\Pricing;

use App\Enums\Billing\BillingInterval;
use App\Enums\Billing\PaymentGateway;
use App\Exceptions\Admin\AdminRefused;
use App\Models\Admin\SuperAdmin;
use App\Models\Billing\Plan;
use App\Models\Billing\PlanPriceHistory;
use App\Services\Admin\Audit\AdminAudit;
use Illuminate\Support\Facades\DB;

/**
 * Change what a plan costs for new buyers, and fill in gateway prices it lacks.
 *
 * Gateway prices can't change, so a new amount is a new price; the old one is
 * kept in the price history, so subscribers still paying it map back to the
 * plan, and it is retired at Stripe only once the new one is saved.
 */
final readonly class PlanPrices
{
    public function __construct(private PricingGateways $gateways, private AdminAudit $audit, private MarginFloor $marginFloor) {}

    /**
     * Set new amounts, in cents per interval; intervals already at that amount are skipped.
     *
     * @param  array<string, int>  $amounts
     *
     * @throws AdminRefused
     */
    public function change(SuperAdmin $actor, Plan $plan, array $amounts, string $reason): Plan
    {
        $changes = [];

        foreach (BillingInterval::cases() as $interval) {
            if (array_key_exists($interval->value, $amounts) && $amounts[$interval->value] !== $plan->priceFor($interval)) {
                $changes[$interval->value] = ['interval' => $interval, 'amount' => $amounts[$interval->value]];
            }
        }

        if ($changes === []) {
            return $plan;
        }

        $this->marginFloor->guardPlan($plan, array_combine(array_map(fn (string $interval): string => "price_{$interval}", array_keys($changes)), array_column($changes, 'amount')));

        $before = $plan->only(['price_monthly', 'price_quarterly', 'price_yearly', 'price_lifetime']);
        $updates = [];
        $history = [];
        $retire = [];

        foreach ($changes as $change) {
            $interval = $change['interval'];
            $updates["price_{$interval->value}"] = $change['amount'];

            foreach ([PaymentGateway::Stripe, PaymentGateway::Razorpay] as $gateway) {
                $column = $interval->gatewayPriceColumn($gateway);
                $old = $column === null ? null : $plan->gatewayPriceId($gateway, $interval);

                if ($column === null || $old === null) {
                    continue;
                }

                $updates[$column] = $change['amount'] > 0 ? $this->newPrice($plan, $gateway, $interval, $change['amount']) : null;
                $history[] = ['plan_id' => $plan->id, 'gateway' => $gateway, 'interval' => $interval, 'price_id' => $old, 'amount_cents' => $plan->priceFor($interval), 'retired_at' => now()];

                if ($gateway === PaymentGateway::Stripe) {
                    $retire[] = $old;
                }
            }
        }

        DB::transaction(function () use ($actor, $plan, $updates, $history, $before, $reason): void {
            foreach ($history as $row) {
                PlanPriceHistory::query()->firstOrCreate(['gateway' => $row['gateway'], 'price_id' => $row['price_id']], $row);
            }

            $plan->update($updates);
            $this->audit->record($actor, 'pricing.plan.prices_changed', $plan, $before, $plan->only(['price_monthly', 'price_quarterly', 'price_yearly', 'price_lifetime']), $reason);
        });

        foreach ($retire as $priceId) {
            $this->gateways->retireStripePrice($priceId);
        }

        return $plan->refresh();
    }

    /**
     * Make the gateway prices a plan's amounts call for but it doesn't have yet; never changes one that exists.
     *
     * @return array<string, string>
     *
     * @throws AdminRefused
     */
    public function sync(SuperAdmin $actor, Plan $plan, PaymentGateway $gateway, string $reason): array
    {
        $created = [];

        if ($gateway === PaymentGateway::Stripe && $plan->getAttribute('stripe_product_id') === null) {
            $created['stripe_product_id'] = $this->gateways->stripeProduct($plan);
            $plan->update(['stripe_product_id' => $created['stripe_product_id']]);
        }

        foreach (BillingInterval::cases() as $interval) {
            $column = $interval->gatewayPriceColumn($gateway);

            if ($column !== null && $plan->priceFor($interval) > 0 && $plan->gatewayPriceId($gateway, $interval) === null) {
                $created[$column] = $this->newPrice($plan, $gateway, $interval, $plan->priceFor($interval));
            }
        }

        if ($created !== []) {
            $plan->update($created);
            $this->audit->record($actor, 'pricing.plan.synced', $plan, null, ['gateway' => $gateway->value, ...$created], $reason);
        }

        return $created;
    }

    /**
     * Make one new gateway price.
     *
     * @throws AdminRefused
     */
    private function newPrice(Plan $plan, PaymentGateway $gateway, BillingInterval $interval, int $amount): string
    {
        if ($gateway === PaymentGateway::Razorpay) {
            return $this->gateways->razorpayPlan($plan, $interval, $amount);
        }

        $product = $plan->getAttribute('stripe_product_id');

        if (! is_string($product) || $product === '') {
            $product = $this->gateways->stripeProduct($plan);
            $plan->update(['stripe_product_id' => $product]);
        }

        return $this->gateways->stripePrice($product, $interval, $amount);
    }
}
