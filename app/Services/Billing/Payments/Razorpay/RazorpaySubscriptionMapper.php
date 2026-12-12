<?php

declare(strict_types=1);

namespace App\Services\Billing\Payments\Razorpay;

use App\Data\Billing\SubscriptionUpdate;
use App\Enums\Billing\BillingInterval;
use App\Enums\Billing\PaymentGateway;
use App\Enums\Billing\SubscriptionStatus;
use App\Models\Billing\Plan;
use Carbon\CarbonImmutable;

/**
 * Read a Razorpay subscription entity into our subscription's attributes.
 *
 * A trial is a delayed first charge: an authenticated subscription starting in the future.
 *
 * @phpstan-import-type SubscriptionAttributes from SubscriptionUpdate
 */
final class RazorpaySubscriptionMapper
{
    /**
     * Map a Razorpay subscription entity.
     *
     * @param  array<array-key, mixed>  $entity
     *
     * @return SubscriptionAttributes
     */
    public function attributes(array $entity, bool $cancelAtCycleEnd = false): array
    {
        $razorpayPlanId = is_string($entity['plan_id'] ?? null) ? $entity['plan_id'] : null;
        $plan = $this->plan($entity, $razorpayPlanId);
        $startAt = $this->timestamp($entity['start_at'] ?? null);
        $status = $this->status(is_string($entity['status'] ?? null) ? $entity['status'] : 'created', $startAt);
        $currentEnd = $this->timestamp($entity['current_end'] ?? null);
        $interval = $plan instanceof Plan && $razorpayPlanId !== null ? $plan->intervalForGatewayPrice(PaymentGateway::Razorpay, $razorpayPlanId) : null;
        $noteInterval = data_get($entity, 'notes.interval');

        return [
            'gateway_id' => is_string($entity['id'] ?? null) ? $entity['id'] : '',
            'gateway_customer_id' => is_string($entity['customer_id'] ?? null) ? $entity['customer_id'] : null,
            'gateway_price' => $razorpayPlanId,
            'status' => $status,
            'interval' => $interval ?? BillingInterval::tryFrom(is_string($noteInterval) ? $noteInterval : ''),
            'plan_id' => $plan?->id,
            'trial_ends_at' => $status === SubscriptionStatus::Trialing ? $startAt : null,
            'ends_at' => match (true) {
                in_array($status, [SubscriptionStatus::Canceled, SubscriptionStatus::IncompleteExpired], true) => $this->timestamp($entity['ended_at'] ?? null) ?? CarbonImmutable::now(),
                $cancelAtCycleEnd => $currentEnd ?? $this->timestamp($entity['charge_at'] ?? null),
                default => null,
            },
            'current_period_starts_at' => $this->timestamp($entity['current_start'] ?? null),
            'current_period_ends_at' => $currentEnd,
        ];
    }

    /** Map Razorpay's status into ours. */
    public function status(string $razorpayStatus, ?CarbonImmutable $startAt = null): SubscriptionStatus
    {
        return match ($razorpayStatus) {
            'authenticated' => $startAt?->isFuture() ? SubscriptionStatus::Trialing : SubscriptionStatus::Incomplete,
            'active' => SubscriptionStatus::Active,
            'pending' => SubscriptionStatus::PastDue,
            'halted' => SubscriptionStatus::Unpaid,
            'paused' => SubscriptionStatus::Paused,
            'cancelled', 'completed' => SubscriptionStatus::Canceled,
            'expired' => SubscriptionStatus::IncompleteExpired,
            default => SubscriptionStatus::Incomplete,
        };
    }

    /**
     * Get the plan paid for: whichever sells the Razorpay plan, else the one our checkout noted.
     *
     * @param  array<array-key, mixed>  $entity
     */
    private function plan(array $entity, ?string $razorpayPlanId): ?Plan
    {
        $byPlan = $razorpayPlanId === null ? null : Plan::findByGatewayPrice(PaymentGateway::Razorpay, $razorpayPlanId);
        $planId = data_get($entity, 'notes.plan_id');

        return $byPlan ?? (is_string($planId) ? Plan::query()->find($planId) : null);
    }

    /** Read a Unix timestamp; Razorpay sends 0 for none. */
    private function timestamp(mixed $value): ?CarbonImmutable
    {
        return is_numeric($value) && (int) $value > 0 ? CarbonImmutable::createFromTimestampUTC((int) $value) : null;
    }
}
