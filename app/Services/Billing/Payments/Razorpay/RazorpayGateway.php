<?php

declare(strict_types=1);

namespace App\Services\Billing\Payments\Razorpay;

use App\Contracts\Billing\PaymentDriver;
use App\Data\Billing\CheckoutSession;
use App\Data\Billing\GatewayCapabilities;
use App\Data\Billing\SubscriptionCheckout;
use App\Enums\Billing\PaymentGateway;
use App\Enums\Billing\SubscriptionStatus;
use App\Exceptions\Billing\BillingRequestRejected;
use App\Exceptions\Billing\PaymentGatewayFailed;
use App\Models\Billing\Subscription;
use App\Models\Workspaces\Workspace;

/**
 * Take payments through Razorpay's checkout modal: cards, UPI, netbanking and wallets.
 *
 * Razorpay has no billing portal and can't undo a cancellation.
 */
final readonly class RazorpayGateway implements PaymentDriver
{
    public function __construct(
        private RazorpayClient $client,
        private RazorpaySubscriptionMapper $mapper,
    ) {}

    /** Get which gateway this is. */
    public function gateway(): PaymentGateway
    {
        return PaymentGateway::Razorpay;
    }

    /** Determine whether the key id and secret are present. */
    public function isConfigured(): bool
    {
        return filled(config('payments.gateways.razorpay.key_id')) && filled(config('payments.gateways.razorpay.key_secret'));
    }

    /** Get what Razorpay can do beyond taking a payment: nothing. */
    public function capabilities(): GatewayCapabilities
    {
        return new GatewayCapabilities(billingPortal: false, resume: false);
    }

    /**
     * Create the Razorpay subscription, record it as incomplete, and give the modal its options.
     *
     * An unfinished earlier checkout for the same choice is reused; one for another choice is cancelled first.
     *
     * @throws PaymentGatewayFailed
     */
    public function checkoutSubscription(SubscriptionCheckout $checkout): CheckoutSession
    {
        $razorpayPlanId = (string) $checkout->plan->gatewayPriceId(PaymentGateway::Razorpay, $checkout->interval);
        $pending = $checkout->workspace->subscriptions()
            ->where('gateway', PaymentGateway::Razorpay)
            ->where('status', SubscriptionStatus::Incomplete)
            ->latest()
            ->first();

        if ($pending !== null && $pending->gateway_price === $razorpayPlanId) {
            return $this->modal($pending->gateway_id, $checkout);
        }

        if ($pending !== null) {
            $this->client->post("subscriptions/{$pending->gateway_id}/cancel", ['cancel_at_cycle_end' => 0]);
            $pending->forceFill(['status' => SubscriptionStatus::IncompleteExpired, 'ends_at' => now()])->save();
        }

        $entity = $this->client->post('subscriptions', array_filter([
            'plan_id' => $razorpayPlanId,
            'total_count' => config()->integer("payments.gateways.razorpay.total_count.{$checkout->interval->value}", 120),
            'quantity' => 1,
            'customer_notify' => 1,
            'start_at' => $checkout->trialDays > 0 ? now()->addDays($checkout->trialDays)->getTimestamp() : null,
            'notes' => ['workspace_id' => $checkout->workspace->id, 'plan_id' => $checkout->plan->id, 'interval' => $checkout->interval->value],
        ]));

        Subscription::query()->create([
            ...$this->mapper->attributes($entity),
            'workspace_id' => $checkout->workspace->id,
            'gateway' => PaymentGateway::Razorpay,
            'plan_id' => $checkout->plan->id,
            'interval' => $checkout->interval,
            'status' => SubscriptionStatus::Incomplete,
            'trial_ends_at' => null,
        ]);

        return $this->modal(is_string($entity['id'] ?? null) ? $entity['id'] : '', $checkout);
    }

    /**
     * Cancel a paid subscription at its cycle end, and one still on trial at once, since it took no money.
     *
     * @throws PaymentGatewayFailed
     */
    public function cancel(Subscription $subscription): Subscription
    {
        $atCycleEnd = $subscription->status !== SubscriptionStatus::Trialing;
        $entity = $this->client->post("subscriptions/{$subscription->gateway_id}/cancel", ['cancel_at_cycle_end' => $atCycleEnd ? 1 : 0]);

        return $this->mirror($subscription, $entity, $atCycleEnd);
    }

    /**
     * Refuse: Razorpay can't undo a cancellation.
     *
     * @throws BillingRequestRejected
     */
    public function resume(Subscription $subscription): Subscription
    {
        throw new BillingRequestRejected('Razorpay does not support undoing a scheduled cancellation.');
    }

    /**
     * Re-read the subscription from Razorpay.
     *
     * @throws PaymentGatewayFailed
     */
    public function syncSubscription(Subscription $subscription): Subscription
    {
        return $this->mirror($subscription, $this->client->get("subscriptions/{$subscription->gateway_id}"), $subscription->onGracePeriod());
    }

    /**
     * Refuse: Razorpay has no billing portal.
     *
     * @throws BillingRequestRejected
     */
    public function billingPortalUrl(Workspace $workspace, string $returnUrl): string
    {
        throw new BillingRequestRejected('Razorpay does not have a billing portal.');
    }

    /**
     * Copy Razorpay's view of the subscription onto the local row, keeping what the answer left out.
     *
     * @param  array<string, mixed>  $entity
     */
    private function mirror(Subscription $subscription, array $entity, bool $cancelAtCycleEnd): Subscription
    {
        $attributes = array_filter(
            $this->mapper->attributes($entity, $cancelAtCycleEnd),
            fn (mixed $value, string $key): bool => ($value !== null && $value !== '') || $key === 'ends_at',
            ARRAY_FILTER_USE_BOTH,
        );

        unset($attributes['gateway_id']);

        $subscription->forceFill($attributes)->save();

        return $subscription;
    }

    /** Get the options Razorpay's checkout modal opens with. */
    private function modal(string $subscriptionId, SubscriptionCheckout $checkout): CheckoutSession
    {
        return CheckoutSession::modal(PaymentGateway::Razorpay, $subscriptionId, array_filter([
            'key' => config()->string('payments.gateways.razorpay.key_id', ''),
            'name' => config()->string('payments.gateways.razorpay.checkout.name', ''),
            'description' => "{$checkout->plan->name} ({$checkout->interval->label()})",
            'subscription_id' => $subscriptionId,
            'prefill' => array_filter(['name' => $checkout->buyer?->name, 'email' => $checkout->buyer->email ?? $checkout->workspace->owner?->email]),
            'theme' => array_filter(['color' => config('payments.gateways.razorpay.checkout.theme_color')]),
            'notes' => ['workspace_id' => $checkout->workspace->id, 'plan_id' => $checkout->plan->id],
        ], fn (mixed $value): bool => ! in_array($value, [[], null, ''], true)));
    }
}
