<?php

declare(strict_types=1);

namespace App\Contracts\Billing;

use App\Data\Billing\CustomerDeleted;
use App\Data\Billing\OneTimePayment;
use App\Data\Billing\PaymentAttemptFailed;
use App\Data\Billing\PaymentReversed;
use App\Data\Billing\SubscriptionUpdate;
use App\Data\Billing\WebhookDelivery;

/** Read one gateway's webhooks: check their signature and turn them into billing events. */
interface WebhookHandler
{
    /** Determine whether a signing secret is configured. */
    public function isConfigured(): bool;

    /** Get the header the gateway puts its signature in. */
    public function signatureHeader(): string;

    /** Determine whether the raw body was signed with the secret. */
    public function hasValidSignature(string $rawBody, string $signature): bool;

    /**
     * Get the delivery, or null for a body that isn't an event.
     *
     * @param  array<string, string>  $headers
     */
    public function delivery(string $rawBody, array $headers): ?WebhookDelivery;

    /**
     * Get what the delivery reports: subscription changes, paid purchases, reversed payments, deleted customers and failed charges.
     *
     * @return list<SubscriptionUpdate|OneTimePayment|PaymentReversed|CustomerDeleted|PaymentAttemptFailed>
     */
    public function events(WebhookDelivery $delivery): array;
}
