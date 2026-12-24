<?php

declare(strict_types=1);

namespace App\Services\Billing\Payments\Razorpay;

use App\Contracts\Billing\WebhookHandler;
use App\Data\Billing\OneTimePayment;
use App\Data\Billing\PaymentAttemptFailed;
use App\Data\Billing\PaymentCard;
use App\Data\Billing\PaymentReversed;
use App\Data\Billing\SubscriptionUpdate;
use App\Data\Billing\WebhookDelivery;
use App\Enums\Billing\OneTimePurchase;
use App\Enums\Billing\PaymentGateway;
use Carbon\CarbonImmutable;

/** Read Razorpay's subscription, failed renewal, order, refund and dispute webhooks. */
final readonly class RazorpayWebhookHandler implements WebhookHandler
{
    public function __construct(
        private RazorpaySubscriptionMapper $mapper,
        private RazorpaySignature $signature,
    ) {}

    /** Determine whether the webhook secret is set. */
    public function isConfigured(): bool
    {
        return filled(config('payments.gateways.razorpay.webhook_secret'));
    }

    /** Get the header Razorpay signs with. */
    public function signatureHeader(): string
    {
        return 'X-Razorpay-Signature';
    }

    /** Determine whether Razorpay signed the body. */
    public function hasValidSignature(string $rawBody, string $signature): bool
    {
        return $this->signature->validWebhook($rawBody, $signature);
    }

    /**
     * Get the delivery, keyed by the event id header, or by a hash of the body when there is none.
     *
     * @param  array<string, string>  $headers
     */
    public function delivery(string $rawBody, array $headers): ?WebhookDelivery
    {
        $payload = json_decode($rawBody, true);

        $event = is_array($payload) ? ($payload['event'] ?? null) : null;

        if (! is_array($payload) || ! is_string($event)) {
            return null;
        }

        $eventId = $headers['x-razorpay-event-id'] ?? 'body_'.hash('sha256', $rawBody);

        return new WebhookDelivery(PaymentGateway::Razorpay, $eventId, $event, array_combine(array_map(strval(...), array_keys($payload)), $payload));
    }

    /**
     * Get what a subscription, order, refund or dispute event reports.
     *
     * @return list<SubscriptionUpdate|OneTimePayment|PaymentReversed|PaymentAttemptFailed>
     */
    public function events(WebhookDelivery $delivery): array
    {
        $payload = $delivery->payload;

        return match ($delivery->type) {
            'subscription.pending' => [...$this->subscription($payload, ended: false), ...$this->paymentFailed($payload)],
            'subscription.authenticated', 'subscription.activated', 'subscription.charged',
            'subscription.halted', 'subscription.paused', 'subscription.resumed', 'subscription.updated' => $this->subscription($payload, ended: false),
            'subscription.cancelled', 'subscription.completed' => $this->subscription($payload, ended: true),
            'order.paid' => $this->orderPaid($payload),
            'refund.processed' => $this->reversal(data_get($payload, 'payload.refund.entity.payment_id') ?? data_get($payload, 'payload.payment.entity.id'), 'Payment refunded', data_get($payload, 'payload.payment.entity'), $this->refundedInPart($payload)),
            'payment.dispute.created' => $this->reversal(data_get($payload, 'payload.dispute.entity.payment_id'), 'Payment disputed', data_get($payload, 'payload.payment.entity')),
            default => [],
        };
    }

    /**
     * Read the subscription a subscription event carries.
     *
     * @param  array<string, mixed>  $payload
     *
     * @return list<SubscriptionUpdate>
     */
    private function subscription(array $payload, bool $ended): array
    {
        $entity = data_get($payload, 'payload.subscription.entity');

        if (! is_array($entity)) {
            return [];
        }

        $workspaceId = data_get($entity, 'notes.workspace_id');

        $cardType = data_get($payload, 'payload.payment.entity.card.type');

        return [new SubscriptionUpdate(
            PaymentGateway::Razorpay,
            $this->mapper->attributes($entity),
            is_string($workspaceId) ? $workspaceId : null,
            $ended,
            is_string($cardType) ? new PaymentCard(null, $cardType) : null,
        )];
    }

    /**
     * Read a renewal charge that failed, which Razorpay reports by moving the subscription to pending while it retries.
     *
     * @param  array<string, mixed>  $payload
     *
     * @return list<PaymentAttemptFailed>
     */
    private function paymentFailed(array $payload): array
    {
        $subscriptionId = data_get($payload, 'payload.subscription.entity.id');
        $customerId = data_get($payload, 'payload.subscription.entity.customer_id');
        $invoiceId = data_get($payload, 'payload.payment.entity.invoice_id');

        return is_string($subscriptionId) ? [new PaymentAttemptFailed(
            PaymentGateway::Razorpay,
            $subscriptionId,
            is_string($customerId) ? $customerId : null,
            is_string($invoiceId) ? $invoiceId : null,
            1,
            null,
        )] : [];
    }

    /**
     * Read a paid order that our checkout made for a purchase.
     *
     * @param  array<string, mixed>  $payload
     *
     * @return list<OneTimePayment>
     */
    private function orderPaid(array $payload): array
    {
        $type = data_get($payload, 'payload.order.entity.notes.type');
        $purchaseId = data_get($payload, 'payload.order.entity.notes.purchase_id');
        $purchase = OneTimePurchase::tryFrom(is_string($type) ? $type : '');

        if ($purchase === null || ! is_string($purchaseId)) {
            return [];
        }

        $paymentId = data_get($payload, 'payload.payment.entity.id');
        $orderId = data_get($payload, 'payload.order.entity.id');
        $customerId = data_get($payload, 'payload.payment.entity.customer_id');

        return [new OneTimePayment(
            gateway: PaymentGateway::Razorpay,
            purchase: $purchase,
            purchaseId: $purchaseId,
            paymentReference: is_string($paymentId) ? $paymentId : null,
            checkoutReference: is_string($orderId) ? $orderId : null,
            customerId: is_string($customerId) ? $customerId : null,
        )];
    }

    /**
     * Determine whether a refund gave back only part of the payment.
     *
     * @param  array<array-key, mixed>  $payload
     */
    private function refundedInPart(array $payload): bool
    {
        $refunded = data_get($payload, 'payload.payment.entity.amount_refunded');
        $amount = data_get($payload, 'payload.payment.entity.amount');

        return is_numeric($refunded) && is_numeric($amount) && $refunded < $amount;
    }

    /**
     * Read a refunded or disputed payment, and whether only part of it went back.
     *
     * @return list<PaymentReversed>
     */
    private function reversal(mixed $paymentId, string $reason, mixed $payment, bool $partial = false): array
    {
        if (! is_string($paymentId) || $paymentId === '') {
            return [];
        }

        $customerId = data_get($payment, 'customer_id');
        $paidAt = data_get($payment, 'created_at');

        return [new PaymentReversed(PaymentGateway::Razorpay, $paymentId, $reason, is_string($customerId) ? $customerId : null, $partial, is_numeric($paidAt) ? CarbonImmutable::createFromTimestampUTC((int) $paidAt) : null)];
    }
}
