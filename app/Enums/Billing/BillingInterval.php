<?php

declare(strict_types=1);

namespace App\Enums\Billing;

/** How often a plan is paid for; lifetime is paid once. */
enum BillingInterval: string
{
    case Monthly = 'monthly';
    case Quarterly = 'quarterly';
    case Yearly = 'yearly';
    case Lifetime = 'lifetime';

    /** Determine whether the interval bills on a repeating cycle. */
    public function isRecurring(): bool
    {
        return $this !== self::Lifetime;
    }

    /** Determine whether the interval is on sale at all, per config('billing.intervals'). */
    public function isEnabledGlobally(): bool
    {
        return (bool) config("billing.intervals.{$this->value}", true);
    }

    /**
     * Get the plans column holding the interval's price or plan id at a gateway.
     *
     * Null where the gateway sells it without one: Razorpay charges a lifetime purchase as a plain order.
     */
    public function gatewayPriceColumn(PaymentGateway $gateway): ?string
    {
        return match ($gateway) {
            PaymentGateway::Stripe => "stripe_price_id_{$this->value}",
            PaymentGateway::Razorpay => $this === self::Lifetime ? null : "razorpay_plan_id_{$this->value}",
        };
    }

    /** Get how many months one cycle covers, or null for lifetime. */
    public function months(): ?int
    {
        return match ($this) {
            self::Monthly => 1,
            self::Quarterly => 3,
            self::Yearly => 12,
            self::Lifetime => null,
        };
    }

    /** Get the label people see. */
    public function label(): string
    {
        return ucfirst($this->value);
    }
}
