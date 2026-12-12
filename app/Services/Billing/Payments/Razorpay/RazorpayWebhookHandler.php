<?php

declare(strict_types=1);

namespace App\Services\Billing\Payments\Razorpay;

use App\Contracts\Billing\WebhookHandler;
use App\Data\Billing\SubscriptionUpdate;
use App\Data\Billing\WebhookDelivery;
use App\Enums\Billing\PaymentGateway;

/** Read Razorpay's subscription webhooks. */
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
     * Get the subscription changes a subscription event reports.
     *
     * @return list<SubscriptionUpdate>
     */
    public function updates(WebhookDelivery $delivery): array
    {
        $entity = data_get($delivery->payload, 'payload.subscription.entity');

        if (! is_array($entity)) {
            return [];
        }

        /** @var array<string, mixed> $entity */
        $workspaceId = data_get($entity, 'notes.workspace_id');
        $workspaceId = is_string($workspaceId) ? $workspaceId : null;

        return match ($delivery->type) {
            'subscription.authenticated', 'subscription.activated', 'subscription.charged', 'subscription.pending',
            'subscription.halted', 'subscription.paused', 'subscription.resumed', 'subscription.updated' => [
                new SubscriptionUpdate(PaymentGateway::Razorpay, $this->mapper->attributes($entity), $workspaceId),
            ],
            'subscription.cancelled', 'subscription.completed' => [
                new SubscriptionUpdate(PaymentGateway::Razorpay, $this->mapper->attributes($entity), $workspaceId, ended: true),
            ],
            default => [],
        };
    }
}
