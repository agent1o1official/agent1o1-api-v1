<?php

declare(strict_types=1);

namespace App\Services\Billing\Payments\Stripe;

use App\Contracts\Billing\WebhookHandler;
use App\Data\Billing\CustomerDeleted;
use App\Data\Billing\OneTimePayment;
use App\Data\Billing\PaymentAttemptFailed;
use App\Data\Billing\PaymentReversed;
use App\Data\Billing\SubscriptionUpdate;
use App\Data\Billing\WebhookDelivery;
use App\Enums\Billing\OneTimePurchase;
use App\Enums\Billing\PaymentGateway;
use Carbon\CarbonImmutable;
use Stripe\Exception\SignatureVerificationException;
use Stripe\WebhookSignature;

/** Read Stripe's subscription, checkout, refund, dispute and customer webhooks. */
final readonly class StripeWebhookHandler implements WebhookHandler
{
    public function __construct(
        private StripeSubscriptionMapper $mapper,
        private StripeCardLookup $cards,
        private StripeChargeLookup $charges,
    ) {}

    /** Determine whether the webhook signing secret is set. */
    public function isConfigured(): bool
    {
        return filled(config('payments.gateways.stripe.webhook.secret'));
    }

    /** Get the header Stripe signs with. */
    public function signatureHeader(): string
    {
        return 'Stripe-Signature';
    }

    /** Determine whether Stripe signed the body, within the timestamp tolerance. */
    public function hasValidSignature(string $rawBody, string $signature): bool
    {
        try {
            return WebhookSignature::verifyHeader(
                $rawBody,
                $signature,
                config()->string('payments.gateways.stripe.webhook.secret'),
                config()->integer('payments.gateways.stripe.webhook.tolerance', 300),
            );
        } catch (SignatureVerificationException) {
            return false;
        }
    }

    /**
     * Get the delivery, keyed by Stripe's event id.
     *
     * @param  array<string, string>  $headers
     */
    public function delivery(string $rawBody, array $headers): ?WebhookDelivery
    {
        $payload = json_decode($rawBody, true);

        $eventId = is_array($payload) ? ($payload['id'] ?? null) : null;

        if (! is_array($payload) || ! is_string($eventId)) {
            return null;
        }

        $type = $payload['type'] ?? null;

        return new WebhookDelivery(PaymentGateway::Stripe, $eventId, is_string($type) ? $type : 'unknown', array_combine(array_map(strval(...), array_keys($payload)), $payload));
    }

    /**
     * Get what a subscription, checkout, refund, dispute or deleted customer event reports.
     *
     * @return list<SubscriptionUpdate|OneTimePayment|PaymentReversed|CustomerDeleted|PaymentAttemptFailed>
     */
    public function events(WebhookDelivery $delivery): array
    {
        $object = data_get($delivery->payload, 'data.object');

        if (! is_array($object)) {
            return [];
        }

        $workspaceId = data_get($object, 'metadata.workspace_id');
        $workspaceId = is_string($workspaceId) ? $workspaceId : null;

        return match ($delivery->type) {
            'customer.subscription.created', 'customer.subscription.updated' => [
                new SubscriptionUpdate(
                    PaymentGateway::Stripe,
                    $this->mapper->attributes($object),
                    $workspaceId,
                    card: data_get($object, 'status') === 'trialing' ? $this->cards->forSubscription($object) : null,
                ),
            ],
            'customer.subscription.deleted' => [
                new SubscriptionUpdate(PaymentGateway::Stripe, $this->mapper->attributes([...$object, 'status' => 'canceled']), $workspaceId, ended: true),
            ],
            'checkout.session.completed' => data_get($object, 'payment_status') === 'unpaid' ? [] : $this->checkoutPaid($object),
            'checkout.session.async_payment_succeeded' => $this->checkoutPaid($object),
            'charge.refunded' => $this->reversal($object, 'Payment refunded', partial: ($object['refunded'] ?? true) !== true),
            'charge.dispute.created' => $this->reversal([...$this->disputedCharge($object), 'payment_intent' => $object['payment_intent'] ?? null], 'Payment disputed'),
            'customer.deleted' => $this->customerDeleted($object),
            'invoice.payment_failed' => [$this->paymentFailed($object)],
            default => [],
        };
    }

    /**
     * Read a paid one-off checkout; a subscription checkout carries no purchase and is left to its subscription events.
     *
     * @param  array<array-key, mixed>  $session
     *
     * @return list<OneTimePayment>
     */
    private function checkoutPaid(array $session): array
    {
        $purchase = OneTimePurchase::tryFrom($this->id(data_get($session, 'metadata.type')) ?? '');
        $purchaseId = $this->id(data_get($session, 'metadata.purchase_id'));

        if ($purchase === null || $purchaseId === null) {
            return [];
        }

        return [new OneTimePayment(
            gateway: PaymentGateway::Stripe,
            purchase: $purchase,
            purchaseId: $purchaseId,
            paymentReference: $this->id($session['payment_intent'] ?? null),
            checkoutReference: $this->id($session['id'] ?? null),
            customerId: $this->id($session['customer'] ?? null),
        )];
    }

    /**
     * Read a refunded or disputed charge, by its payment intent; Stripe sends a refund of part of it the same way, without marking the charge refunded.
     *
     * @param  array<array-key, mixed>  $charge
     *
     * @return list<PaymentReversed>
     */
    private function reversal(array $charge, string $reason, bool $partial = false): array
    {
        $paymentIntent = $this->id($charge['payment_intent'] ?? null);

        $paidAt = $charge['created'] ?? null;

        return $paymentIntent === null ? [] : [new PaymentReversed(PaymentGateway::Stripe, $paymentIntent, $reason, $this->id($charge['customer'] ?? null), $partial, is_numeric($paidAt) ? CarbonImmutable::createFromTimestampUTC((int) $paidAt) : null)];
    }

    /**
     * Read a failed invoice charge: which subscription, how many tries so far, and when Stripe tries again.
     *
     * @param  array<array-key, mixed>  $invoice
     */
    private function paymentFailed(array $invoice): PaymentAttemptFailed
    {
        $next = $invoice['next_payment_attempt'] ?? null;

        return new PaymentAttemptFailed(
            PaymentGateway::Stripe,
            $this->id($invoice['subscription'] ?? data_get($invoice, 'parent.subscription_details.subscription')),
            $this->id($invoice['customer'] ?? null),
            $this->id($invoice['id'] ?? null),
            max(1, is_numeric($invoice['attempt_count'] ?? null) ? (int) $invoice['attempt_count'] : 1),
            is_numeric($next) ? CarbonImmutable::createFromTimestampUTC((int) $next) : null,
        );
    }

    /**
     * Read a customer Stripe deleted.
     *
     * @param  array<array-key, mixed>  $customer
     *
     * @return list<CustomerDeleted>
     */
    private function customerDeleted(array $customer): array
    {
        $customerId = $this->id($customer['id'] ?? null);

        return $customerId === null ? [] : [new CustomerDeleted(PaymentGateway::Stripe, $customerId)];
    }

    /**
     * Get the charge a dispute is about; the dispute itself doesn't say who paid it or when.
     *
     * @param  array<array-key, mixed>  $dispute
     *
     * @return array<array-key, mixed>
     */
    private function disputedCharge(array $dispute): array
    {
        $charge = $dispute['charge'] ?? null;

        if (is_array($charge) && $this->id($charge['customer'] ?? null) !== null) {
            return $charge;
        }

        $chargeId = $this->id($charge);

        return $chargeId === null ? [] : $this->charges->find($chargeId);
    }

    /** Read an id Stripe sends either as a string or as an expanded object. */
    private function id(mixed $value): ?string
    {
        $value = is_array($value) ? ($value['id'] ?? null) : $value;

        return is_string($value) && $value !== '' ? $value : null;
    }
}
