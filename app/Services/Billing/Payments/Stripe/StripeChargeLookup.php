<?php

declare(strict_types=1);

namespace App\Services\Billing\Payments\Stripe;

use Stripe\Exception\ApiErrorException;
use Stripe\StripeClient;

/** Find who paid a charge; a dispute names only the charge. */
final readonly class StripeChargeLookup
{
    public function __construct(private StripeClient $stripe) {}

    /** Get the charge's customer, or null when it has none or Stripe can't say. */
    public function customer(string $chargeId): ?string
    {
        try {
            $customer = $this->stripe->charges->retrieve($chargeId)->customer;
        } catch (ApiErrorException $exception) {
            report($exception);

            return null;
        }

        return is_string($customer) ? $customer : $customer?->id;
    }
}
