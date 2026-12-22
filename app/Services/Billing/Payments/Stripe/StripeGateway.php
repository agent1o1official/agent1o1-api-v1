<?php

declare(strict_types=1);

namespace App\Services\Billing\Payments\Stripe;

use App\Contracts\Billing\PaymentDriver;
use App\Data\Billing\CheckoutSession;
use App\Data\Billing\GatewayCapabilities;
use App\Data\Billing\InvoiceData;
use App\Data\Billing\InvoicePage;
use App\Data\Billing\OneTimeCheckout;
use App\Data\Billing\SubscriptionCheckout;
use App\Enums\Billing\BillingInterval;
use App\Enums\Billing\PaymentGateway;
use App\Exceptions\Billing\BillingRequestRejected;
use App\Exceptions\Billing\ChargeUnconfirmed;
use App\Exceptions\Billing\PaymentGatewayFailed;
use App\Models\Billing\Plan;
use App\Models\Billing\PricingCoupon;
use App\Models\Billing\Subscription;
use App\Models\Workspaces\Workspace;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\Cache;
use Stripe\Exception\ApiErrorException;
use Stripe\Invoice as StripeInvoice;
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
        return new GatewayCapabilities(billingPortal: true, resume: true, retentionDiscount: true);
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

        $this->abandonCheckout($checkout->workspace);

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
            ...(PricingCoupon::query()->where('is_active', true)->exists() ? ['allow_promotion_codes' => true] : []),
        ]));

        // Stripe closes a session by itself after a day, so it needs remembering no longer.
        Cache::put($this->checkoutKey($checkout->workspace), $session->id, now()->addDay());

        return CheckoutSession::redirect(PaymentGateway::Stripe, $session->id, (string) $session->url);
    }

    /**
     * Expire the workspace's last checkout session; one already paid and not yet reported blocks another.
     *
     * @throws BillingRequestRejected
     */
    public function abandonCheckout(Workspace $workspace): void
    {
        $sessionId = Cache::get($this->checkoutKey($workspace));

        if (! is_string($sessionId)) {
            return;
        }

        try {
            $this->stripe->checkout->sessions->expire($sessionId);
        } catch (ApiErrorException) {
            $this->assertNotAwaitingConfirmation($sessionId);
        }

        Cache::forget($this->checkoutKey($workspace));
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
            ...($checkout->allowPromotionCodes ? ['allow_promotion_codes' => true] : []),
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
     * End the trial now.
     *
     * @throws PaymentGatewayFailed
     */
    public function endTrial(Subscription $subscription): void
    {
        $this->mirror($subscription, $this->call(fn (): StripeSubscription => $this->stripe->subscriptions->update($subscription->gateway_id, ['trial_end' => 'now'])));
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

    /**
     * Swap the subscription's price in place, keeping a running trial and prorating the difference.
     *
     * @throws PaymentGatewayFailed
     * @throws BillingRequestRejected
     */
    public function swap(Subscription $subscription, Plan $plan, BillingInterval $interval): Subscription
    {
        $updated = $this->call(fn (): StripeSubscription => $this->stripe->subscriptions->update($subscription->gateway_id, [
            'items' => [['id' => $this->itemId($subscription), 'price' => $this->priceFor($plan, $interval)]],
            'proration_behavior' => 'create_prorations',
            'payment_behavior' => 'allow_incomplete',
            'cancel_at_period_end' => false,
            'metadata' => ['plan_id' => $plan->id, 'interval' => $interval->value],
        ]));

        $this->mirror($subscription, $updated);
        $subscription->forceFill(['plan_id' => $plan->id, 'interval' => $interval])->save();

        return $subscription;
    }

    /**
     * Get Stripe's own preview of the invoice a swap would produce.
     *
     * @throws PaymentGatewayFailed
     * @throws BillingRequestRejected
     */
    public function previewSwap(Subscription $subscription, Plan $plan, BillingInterval $interval): InvoiceData
    {
        return $this->invoiceData($this->call(fn (): StripeInvoice => $this->stripe->invoices->createPreview([
            'customer' => $this->customers->createOrGet($subscription->workspace),
            'subscription' => $subscription->gateway_id,
            'subscription_details' => [
                'items' => [['id' => $this->itemId($subscription), 'price' => $this->priceFor($plan, $interval)]],
                'proration_behavior' => 'create_prorations',
            ],
        ])));
    }

    /**
     * Get a page of invoices, walking Stripe's list by invoice id.
     *
     * @throws PaymentGatewayFailed
     */
    public function invoices(Workspace $workspace, int $perPage, ?string $cursor): InvoicePage
    {
        $customerId = $workspace->billingCustomerId(PaymentGateway::Stripe);

        if ($customerId === null) {
            return new InvoicePage([], null);
        }

        $list = $this->call(fn () => $this->stripe->invoices->all(array_filter([
            'customer' => $customerId,
            'limit' => $perPage,
            'starting_after' => $cursor,
        ])));

        $invoices = array_values(array_map($this->invoiceData(...), $list->data));
        $last = end($invoices);

        return new InvoicePage($invoices, $list->has_more && $last !== false ? $last->id : null);
    }

    /** Get Stripe's preview of the next charge, or null when nothing will be billed again. */
    public function upcomingInvoice(Workspace $workspace): ?InvoiceData
    {
        $customerId = $workspace->billingCustomerId(PaymentGateway::Stripe);

        if ($customerId === null) {
            return null;
        }

        try {
            return $this->invoiceData($this->stripe->invoices->createPreview(['customer' => $customerId]));
        } catch (ApiErrorException) {
            return null;
        }
    }

    /** Find one of the workspace's invoices; another customer's invoice is not found. */
    public function findInvoice(Workspace $workspace, string $invoiceId): ?InvoiceData
    {
        $customerId = $workspace->billingCustomerId(PaymentGateway::Stripe);

        if ($customerId === null) {
            return null;
        }

        try {
            $invoice = $this->stripe->invoices->retrieve($invoiceId);
        } catch (ApiErrorException) {
            return null;
        }

        $owner = is_string($invoice->customer) ? $invoice->customer : $invoice->customer?->id;

        return $owner === $customerId ? $this->invoiceData($invoice) : null;
    }

    /**
     * Invoice the overage and pay it from the saved card at once; a declined charge voids the invoice.
     *
     * The reference is an idempotency key, so a retried attempt can't invoice twice.
     *
     * @throws PaymentGatewayFailed
     * @throws BillingRequestRejected
     * @throws ChargeUnconfirmed
     */
    public function chargeOverage(Workspace $workspace, string $description, int $amountCents, string $reference): string
    {
        $customerId = $workspace->billingCustomerId(PaymentGateway::Stripe)
            ?? throw new BillingRequestRejected('This workspace has no Stripe customer to invoice.');
        $metadata = ['type' => 'credit_overage', 'overage_invoice_id' => $reference];

        $invoice = $this->call(function () use ($customerId, $description, $amountCents, $reference, $metadata): StripeInvoice {
            // The item goes straight onto its own draft: a pending one left by a failed step would be swept into the next renewal and billed twice.
            $invoice = $this->stripe->invoices->create(
                ['customer' => $customerId, 'currency' => config()->string('payments.currency'), 'pending_invoice_items_behavior' => 'exclude', 'auto_advance' => false, 'metadata' => $metadata],
                ['idempotency_key' => "overage-invoice:{$reference}"],
            );

            $this->stripe->invoiceItems->create(
                ['customer' => $customerId, 'invoice' => $invoice->id, 'amount' => $amountCents, 'currency' => config()->string('payments.currency'), 'description' => $description, 'metadata' => $metadata],
                ['idempotency_key' => "overage-item:{$reference}"],
            );

            return $this->stripe->invoices->finalizeInvoice($invoice->id);
        });

        try {
            $this->stripe->invoices->pay($invoice->id);
        } catch (ApiErrorException $exception) {
            // A lost answer can follow a successful charge, which must not be billed again.
            try {
                if ($this->stripe->invoices->retrieve($invoice->id)->status !== 'paid') {
                    $this->stripe->invoices->voidInvoice($invoice->id);

                    throw new PaymentGatewayFailed(PaymentGateway::Stripe, $exception->getMessage(), $exception);
                }
            } catch (ApiErrorException $unknown) {
                throw new ChargeUnconfirmed(PaymentGateway::Stripe, $unknown->getMessage(), $unknown);
            }
        }

        return $invoice->id;
    }

    /**
     * Add a repeating coupon to the subscription; Stripe replaces the whole discount list, so existing ones are sent back.
     *
     * @throws PaymentGatewayFailed
     */
    public function applyRetentionDiscount(Subscription $subscription, int $percent, int $months): void
    {
        $couponId = "retention-{$percent}pct-{$months}mo";

        $this->call(function () use ($subscription, $percent, $months, $couponId): void {
            try {
                $this->stripe->coupons->retrieve($couponId);
            } catch (ApiErrorException) {
                $this->stripe->coupons->create([
                    'id' => $couponId,
                    'name' => "Stay with us: {$percent}% off for {$months} months",
                    'percent_off' => $percent,
                    'duration' => 'repeating',
                    'duration_in_months' => $months,
                ], ['idempotency_key' => "coupon:{$couponId}"]);
            }

            $discounts = [];

            foreach ($this->stripe->subscriptions->retrieve($subscription->gateway_id)->discounts ?? [] as $discount) {
                $discounts[] = ['discount' => is_string($discount) ? $discount : $discount->id];
            }

            $this->stripe->subscriptions->update($subscription->gateway_id, ['discounts' => [...$discounts, ['coupon' => $couponId]]]);
        });
    }

    /**
     * Refuse a new checkout while a completed one has no subscription here yet.
     *
     * @throws BillingRequestRejected
     */
    private function assertNotAwaitingConfirmation(string $sessionId): void
    {
        try {
            $session = $this->stripe->checkout->sessions->retrieve($sessionId);
        } catch (ApiErrorException $exception) {
            report($exception);

            return;
        }

        $subscriptionId = is_string($session->subscription) ? $session->subscription : $session->subscription?->id;

        if ($session->status === 'complete' && ! Subscription::query()->where('gateway', PaymentGateway::Stripe)->where('gateway_id', $subscriptionId)->exists()) {
            throw new BillingRequestRejected('Your last checkout is still being confirmed. Try again in a moment.', 409);
        }
    }

    /** Get the cache key of the workspace's last checkout session. */
    private function checkoutKey(Workspace $workspace): string
    {
        return "billing:checkout-session:{$workspace->id}";
    }

    /**
     * Get the Stripe price for a plan and interval.
     *
     * @throws BillingRequestRejected
     */
    private function priceFor(Plan $plan, BillingInterval $interval): string
    {
        return $plan->gatewayPriceId(PaymentGateway::Stripe, $interval)
            ?? throw new BillingRequestRejected("Plan [{$plan->slug}] has no Stripe price for [{$interval->value}].");
    }

    /**
     * Get the id of the subscription's one item, which a swap replaces.
     *
     * @throws PaymentGatewayFailed
     */
    private function itemId(Subscription $subscription): string
    {
        $remote = $this->call(fn (): StripeSubscription => $this->stripe->subscriptions->retrieve($subscription->gateway_id));

        return $remote->items->data[0]->id;
    }

    /** Read a Stripe invoice. */
    private function invoiceData(StripeInvoice $invoice): InvoiceData
    {
        $total = $invoice->total;
        $line = $invoice->lines->data[0] ?? null;

        return new InvoiceData(
            gateway: PaymentGateway::Stripe,
            id: $invoice->id ?? 'upcoming',
            number: $invoice->number ?? null,
            status: $invoice->status ?? 'draft',
            currency: $invoice->currency,
            description: ($invoice->description ?? null) ?? $line?->description,
            total: $total,
            subtotal: $invoice->subtotal,
            tax: max(0, $total - ($invoice->total_excluding_tax ?? $total)),
            amountDue: $invoice->amount_due,
            date: CarbonImmutable::createFromTimestampUTC($invoice->created),
            dueDate: isset($invoice->due_date) ? CarbonImmutable::createFromTimestampUTC($invoice->due_date) : null,
            hostedUrl: $invoice->hosted_invoice_url ?? null,
            pdfUrl: $invoice->invoice_pdf ?? null,
        );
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

        $subscription->forceFill($attributes);

        // A new end date earns its own reminder; the webhook that follows sees no change to reset it.
        if ($subscription->isDirty('ends_at')) {
            $subscription->forceFill(['end_reminded_at' => null]);
        }

        $subscription->save();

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
