<?php

declare(strict_types=1);

namespace App\Services\Billing\Payments\Stripe;

use App\Contracts\Billing\PaymentDriver;
use App\Data\Billing\CheckoutSession;
use App\Data\Billing\GatewayCapabilities;
use App\Data\Billing\OneTimeCheckout;
use App\Data\Billing\SubscriptionCheckout;
use App\Enums\Billing\PaymentGateway;
use App\Exceptions\Billing\BillingRequestRejected;
use App\Exceptions\Billing\PaymentGatewayFailed;
use App\Models\Billing\Subscription;
use App\Models\Workspaces\Workspace;
use Closure;
use Stripe\Exception\ApiErrorException;
use Stripe\StripeClient;
use Stripe\Subscription as StripeSubscription;

/** Take payments through Stripe Checkout, and manage Stripe subscriptions. */
final readonly class StripeGateway implements PaymentDriver
{
    public function __construct(
        private StripeClient $stripe,
        private StripeCustomers $customers,
        private StripeSubscriptionMapper $mapper,
    ) {}

    /** Get which gateway this is. */
    public function gateway(): PaymentGateway
    {
        return PaymentGateway::Stripe;
    }

    /** Determine whether the secret key is present. */
    public function isConfigured(): bool
    {
        return filled(config('payments.gateways.stripe.secret'));
    }

    /** Get what Stripe can do: a billing portal and undoing a cancellation. */
    public function capabilities(): GatewayCapabilities
    {
        return new GatewayCapabilities(billingPortal: true, resume: true);
    }

    /**
     * Start a Stripe Checkout session for the subscription.
     *
     * A trial is a length in days, so it starts when the customer finishes checkout.
     *
     * @throws PaymentGatewayFailed
     * @throws BillingRequestRejected
     */
    public function checkoutSubscription(SubscriptionCheckout $checkout): CheckoutSession
    {
        $price = $checkout->plan->gatewayPriceId(PaymentGateway::Stripe, $checkout->interval)
            ?? throw new BillingRequestRejected("Plan [{$checkout->plan->slug}] has no Stripe price for [{$checkout->interval->value}].");

        $metadata = [
            'workspace_id' => $checkout->workspace->id,
            'plan_id' => $checkout->plan->id,
            'interval' => $checkout->interval->value,
        ];

        $session = $this->call(fn () => $this->stripe->checkout->sessions->create([
            'mode' => 'subscription',
            'customer' => $this->customers->createOrGet($checkout->workspace),
            'line_items' => [['price' => $price, 'quantity' => 1]],
            'subscription_data' => array_filter([
                'metadata' => $metadata,
                'trial_period_days' => $checkout->trialDays > 0 ? $checkout->trialDays : null,
            ]),
            'metadata' => $metadata,
            'client_reference_id' => $checkout->workspace->id,
            'success_url' => $checkout->successUrl,
            'cancel_url' => $checkout->cancelUrl,
        ]));

        return CheckoutSession::redirect(PaymentGateway::Stripe, $session->id, (string) $session->url);
    }

    /**
     * Start a Stripe Checkout session for one payment; its invoice carries the same metadata.
     *
     * @throws PaymentGatewayFailed
     */
    public function checkoutOneTime(OneTimeCheckout $checkout): CheckoutSession
    {
        $metadata = $checkout->metadata();

        $lineItem = $checkout->gatewayPriceId !== null
            ? ['price' => $checkout->gatewayPriceId, 'quantity' => 1]
            : ['quantity' => 1, 'price_data' => [
                'currency' => config()->string('payments.currency'),
                'unit_amount' => $checkout->amountCents,
                'product_data' => ['name' => $checkout->description],
            ]];

        $session = $this->call(fn () => $this->stripe->checkout->sessions->create([
            'mode' => 'payment',
            'customer' => $this->customers->createOrGet($checkout->workspace),
            'line_items' => [$lineItem],
            'invoice_creation' => ['enabled' => true, 'invoice_data' => ['metadata' => $metadata]],
            'payment_intent_data' => ['metadata' => $metadata],
            'metadata' => $metadata,
            'client_reference_id' => $checkout->workspace->id,
            'success_url' => $checkout->successUrl,
            'cancel_url' => $checkout->cancelUrl,
        ]));

        return CheckoutSession::redirect(PaymentGateway::Stripe, $session->id, (string) $session->url);
    }

    /**
     * Schedule the end for when the paid period, or the trial, ends.
     *
     * @throws PaymentGatewayFailed
     */
    public function cancel(Subscription $subscription): Subscription
    {
        return $this->mirror($subscription, $this->call(fn (): StripeSubscription => $this->stripe->subscriptions->update(
            $subscription->gateway_id,
            ['cancel_at_period_end' => true],
        )));
    }

    /**
     * Undo the scheduled cancellation.
     *
     * @throws PaymentGatewayFailed
     */
    public function resume(Subscription $subscription): Subscription
    {
        return $this->mirror($subscription, $this->call(fn (): StripeSubscription => $this->stripe->subscriptions->update(
            $subscription->gateway_id,
            ['cancel_at_period_end' => false],
        )));
    }

    /**
     * Re-read the subscription from Stripe.
     *
     * @throws PaymentGatewayFailed
     */
    public function syncSubscription(Subscription $subscription): Subscription
    {
        return $this->mirror($subscription, $this->call(fn (): StripeSubscription => $this->stripe->subscriptions->retrieve($subscription->gateway_id)));
    }

    /**
     * Open Stripe's customer portal.
     *
     * @throws PaymentGatewayFailed
     */
    public function billingPortalUrl(Workspace $workspace, string $returnUrl): string
    {
        $session = $this->call(fn () => $this->stripe->billingPortal->sessions->create([
            'customer' => $this->customers->createOrGet($workspace),
            'return_url' => $returnUrl,
        ]));

        return (string) $session->url;
    }

    /** Copy Stripe's view of the subscription onto the local row, keeping what the answer left out. */
    private function mirror(Subscription $subscription, StripeSubscription $remote): Subscription
    {
        $attributes = array_filter(
            $this->mapper->attributes($remote->toArray()),
            fn (mixed $value, string $key): bool => $value !== null || $key === 'ends_at',
            ARRAY_FILTER_USE_BOTH,
        );

        unset($attributes['gateway_id']);

        $subscription->forceFill($attributes)->save();

        return $subscription;
    }

    /**
     * Run a Stripe call, turning its failures into one exception with Stripe's message.
     *
     * @template TResult
     *
     * @param  Closure(): TResult  $call
     *
     * @return TResult
     *
     * @throws PaymentGatewayFailed
     */
    private function call(Closure $call): mixed
    {
        try {
            return $call();
        } catch (ApiErrorException $exception) {
            throw new PaymentGatewayFailed(PaymentGateway::Stripe, $exception->getMessage(), $exception);
        }
    }
}
