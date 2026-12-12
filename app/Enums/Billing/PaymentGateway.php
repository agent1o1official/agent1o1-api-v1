<?php

declare(strict_types=1);

namespace App\Enums\Billing;

/** A payment processor a workspace can pay through. */
enum PaymentGateway: string
{
    case Stripe = 'stripe';
    case Razorpay = 'razorpay';

    /** Get the label people see. */
    public function label(): string
    {
        return ucfirst($this->value);
    }

    /** Get what the person paying is choosing, by payment method. */
    public function paymentMethodsLabel(): string
    {
        return match ($this) {
            self::Stripe => 'Cards, Apple Pay and Google Pay',
            self::Razorpay => 'Cards, UPI, netbanking and wallets',
        };
    }

    /** Get how the frontend completes a checkout: a hosted page redirect or Razorpay's modal. */
    public function checkoutFlow(): string
    {
        return match ($this) {
            self::Stripe => 'redirect',
            self::Razorpay => 'modal',
        };
    }
}
