<?php

declare(strict_types=1);

namespace App\Services\Billing\Payments\Stripe;

use App\Data\Billing\SubscriptionUpdate;
use App\Enums\Billing\BillingInterval;
use App\Enums\Billing\PaymentGateway;
use App\Enums\Billing\SubscriptionStatus;
use App\Models\Billing\Plan;
use Carbon\CarbonImmutable;

/**
 * Read a Stripe subscription object into our subscription's attributes.
 *
 * @phpstan-import-type SubscriptionAttributes from SubscriptionUpdate
 */
final class StripeSubscriptionMapper
{
    /**
     * Map a Stripe subscription object.
     *
     * @param  array<array-key, mixed>  $object
     *
     * @return SubscriptionAttributes
     */
    public function attributes(array $object): array
    {
        $item = data_get($object, 'items.data.0', []);
        $priceId = data_get($item, 'price.id');
        $priceId = is_string($priceId) ? $priceId : null;
        $plan = $this->plan($object, $priceId);
        $status = SubscriptionStatus::tryFrom($this->string($object['status'] ?? null) ?? '') ?? SubscriptionStatus::Incomplete;
        $trialEndsAt = $this->timestamp($object['trial_end'] ?? null);
        $periodEnd = $this->timestamp($object['current_period_end'] ?? data_get($item, 'current_period_end'));

        return [
            'gateway_id' => (string) $this->string($object['id'] ?? null),
            'gateway_customer_id' => $this->string(data_get($object, 'customer.id', $object['customer'] ?? null)),
            'gateway_price' => $priceId,
            'status' => $status,
            'interval' => $this->interval($plan, $priceId, data_get($item, 'price.recurring')),
            'plan_id' => $plan?->id,
            'trial_ends_at' => $trialEndsAt,
            'ends_at' => $this->endsAt($object, $status, $trialEndsAt, $periodEnd),
            'current_period_starts_at' => $this->timestamp($object['current_period_start'] ?? data_get($item, 'current_period_start')),
            'current_period_ends_at' => $periodEnd,
        ];
    }

    /**
     * Get when the subscription stops entitling: when it ended, or the end of the period it is cancelled at.
     *
     * @param  array<array-key, mixed>  $object
     */
    private function endsAt(array $object, SubscriptionStatus $status, ?CarbonImmutable $trialEndsAt, ?CarbonImmutable $periodEnd): ?CarbonImmutable
    {
        if (in_array($status, [SubscriptionStatus::Canceled, SubscriptionStatus::IncompleteExpired], true)) {
            return $this->timestamp($object['ended_at'] ?? $object['canceled_at'] ?? null) ?? CarbonImmutable::now();
        }

        if (($object['cancel_at_period_end'] ?? false) === true) {
            return $status === SubscriptionStatus::Trialing && $trialEndsAt instanceof CarbonImmutable ? $trialEndsAt : $periodEnd;
        }

        return $this->timestamp($object['cancel_at'] ?? null);
    }

    /**
     * Get the plan paid for: whichever sells the price, else the one our checkout stamped on it.
     *
     * @param  array<array-key, mixed>  $object
     */
    private function plan(array $object, ?string $priceId): ?Plan
    {
        $byPrice = $priceId === null ? null : Plan::findByGatewayPrice(PaymentGateway::Stripe, $priceId);
        $planId = $this->string(data_get($object, 'metadata.plan_id'));

        return $byPrice ?? ($planId === null ? null : Plan::query()->find($planId));
    }

    /** Get the interval, from the plan's prices or Stripe's recurring settings. */
    private function interval(?Plan $plan, ?string $priceId, mixed $recurring): ?BillingInterval
    {
        $interval = $plan instanceof Plan && $priceId !== null ? $plan->intervalForGatewayPrice(PaymentGateway::Stripe, $priceId) : null;

        $count = data_get($recurring, 'interval_count', 1);

        return $interval ?? match ([data_get($recurring, 'interval'), is_numeric($count) ? (int) $count : 1]) {
            ['month', 1] => BillingInterval::Monthly,
            ['month', 3] => BillingInterval::Quarterly,
            ['year', 1], ['month', 12] => BillingInterval::Yearly,
            default => null,
        };
    }

    /** Read a Unix timestamp. */
    private function timestamp(mixed $value): ?CarbonImmutable
    {
        return is_numeric($value) ? CarbonImmutable::createFromTimestampUTC((int) $value) : null;
    }

    /** Read a non-empty string. */
    private function string(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }
}
