<?php

declare(strict_types=1);

namespace App\Services\Billing\Payments\Razorpay;

/** Check the HMAC signatures Razorpay puts on payments and webhooks. */
final class RazorpaySignature
{
    /** Determine whether an order payment reported by the checkout modal is genuine. */
    public function validOrderPayment(string $orderId, string $paymentId, string $signature): bool
    {
        return $this->matches("{$orderId}|{$paymentId}", $signature, config()->string('payments.gateways.razorpay.key_secret', ''));
    }

    /** Determine whether a subscription payment reported by the checkout modal is genuine. */
    public function validSubscriptionPayment(string $subscriptionId, string $paymentId, string $signature): bool
    {
        return $this->matches("{$paymentId}|{$subscriptionId}", $signature, config()->string('payments.gateways.razorpay.key_secret', ''));
    }

    /** Determine whether a webhook body is genuine. */
    public function validWebhook(string $rawBody, string $signature): bool
    {
        return $this->matches($rawBody, $signature, config()->string('payments.gateways.razorpay.webhook_secret', ''));
    }

    /** Compare a SHA-256 HMAC in constant time. */
    private function matches(string $payload, string $signature, string $secret): bool
    {
        return $secret !== '' && $signature !== '' && hash_equals(hash_hmac('sha256', $payload, $secret), $signature);
    }
}
