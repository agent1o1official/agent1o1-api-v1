<?php

declare(strict_types=1);

namespace App\Services\Billing\Payments\Stripe;

use Stripe\Exception\ApiErrorException;
use Stripe\StripeClient;

/** Find a charge, for who paid it and when; a dispute names only the charge. */
final readonly class StripeChargeLookup
{
    public function __construct(private StripeClient $stripe) {}

    /**
     * Get the charge as Stripe sends it, or nothing when Stripe can't say.
     *
     * @return array<array-key, mixed>
     */
    public function find(string $chargeId): array
    {
        try {
            return $this->stripe->charges->retrieve($chargeId)->toArray();
        } catch (ApiErrorException $exception) {
            report($exception);

            return [];
        }
    }
}
