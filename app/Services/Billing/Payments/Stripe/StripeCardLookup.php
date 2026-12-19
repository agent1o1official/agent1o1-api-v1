<?php

declare(strict_types=1);

namespace App\Services\Billing\Payments\Stripe;

use App\Data\Billing\PaymentCard;
use Stripe\Exception\ApiErrorException;
use Stripe\StripeClient;

/** Read the card behind a Stripe subscription, for the trial checks. */
final readonly class StripeCardLookup
{
    public function __construct(
        private StripeClient $stripe,
    ) {}

    /**
     * Get the card of the subscription's default payment method, looking it up when only its id was sent.
     *
     * @param  array<array-key, mixed>  $subscription
     */
    public function forSubscription(array $subscription): PaymentCard
    {
        $paymentMethod = $subscription['default_payment_method'] ?? null;

        if (is_string($paymentMethod) && $paymentMethod !== '') {
            try {
                $paymentMethod = $this->stripe->paymentMethods->retrieve($paymentMethod)->toArray();
            } catch (ApiErrorException $exception) {
                report($exception);

                return new PaymentCard(null, null);
            }
        }

        $fingerprint = data_get($paymentMethod, 'card.fingerprint');
        $funding = data_get($paymentMethod, 'card.funding');

        return new PaymentCard(is_string($fingerprint) ? $fingerprint : null, is_string($funding) ? $funding : null);
    }
}
