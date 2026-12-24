<?php

declare(strict_types=1);

namespace App\Services\Billing\Payments\Razorpay;

use App\Contracts\Billing\PaymentDriver;
use App\Data\Billing\CheckoutSession;
use App\Data\Billing\GatewayCapabilities;
use App\Data\Billing\InvoiceData;
use App\Data\Billing\InvoicePage;
use App\Data\Billing\OneTimeCheckout;
use App\Data\Billing\SubscriptionCheckout;
use App\Enums\Billing\BillingInterval;
use App\Enums\Billing\PaymentGateway;
use App\Enums\Billing\SubscriptionStatus;
use App\Exceptions\Billing\BillingRequestRejected;
use App\Exceptions\Billing\ChargeUnconfirmed;
use App\Exceptions\Billing\PaymentGatewayFailed;
use App\Models\Billing\Plan;
use App\Models\Billing\Subscription;
use App\Models\Workspaces\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Str;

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
        return new GatewayCapabilities(billingPortal: false, resume: false, retentionDiscount: false);
    }

    /**
     * Create the Razorpay subscription, record it as incomplete, and give the modal its options.
     *
     * An unfinished earlier checkout for the same choice is reused; one for another choice is cancelled first.
     * One Razorpay has already closed, such as a trial left unauthorised past its start, is replaced.
     * One the customer already authorised blocks another checkout until its webhook or confirmation arrives.
     *
     * @throws BillingRequestRejected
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

        if ($pending !== null) {
            $status = $this->client->get("subscriptions/{$pending->gateway_id}")['status'] ?? null;

            // The customer may have paid before the webhook arrived, so it must not be cancelled or paid again.
            if (in_array($status, ['authenticated', 'active', 'pending'], true)) {
                throw new BillingRequestRejected('Your last checkout is still being confirmed. Try again in a moment.', 409);
            }

            $closed = in_array($status, ['expired', 'cancelled', 'completed'], true);

            if (! $closed && $pending->gateway_price === $razorpayPlanId) {
                return $this->modal($pending->gateway_id, $checkout);
            }

            if (! $closed) {
                $this->client->post("subscriptions/{$pending->gateway_id}/cancel", ['cancel_at_cycle_end' => 0]);
            }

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
     * Cancel an unpaid subscription left by an earlier checkout; one the customer already authorised blocks another.
     *
     * @throws BillingRequestRejected
     */
    public function abandonCheckout(Workspace $workspace): void
    {
        $pending = $workspace->subscriptions()
            ->where('gateway', PaymentGateway::Razorpay)
            ->where('status', SubscriptionStatus::Incomplete)
            ->get();

        foreach ($pending as $subscription) {
            try {
                $this->client->post("subscriptions/{$subscription->gateway_id}/cancel", ['cancel_at_cycle_end' => 0]);
            } catch (PaymentGatewayFailed $exception) {
                report($exception);

                if ($this->remoteStatus($subscription->gateway_id) === 'open') {
                    continue;
                }
            }

            $subscription->forceFill(['status' => SubscriptionStatus::IncompleteExpired, 'ends_at' => now()])->save();
        }
    }

    /**
     * Refuse when an earlier order is paid; Razorpay has no way to close an unpaid one.
     *
     * @throws BillingRequestRejected
     */
    public function closeOneTimeCheckout(string $reference): void
    {
        try {
            $status = $this->client->get("orders/{$reference}")['status'] ?? null;
        } catch (PaymentGatewayFailed $exception) {
            report($exception);

            return;
        }

        if ($status === 'paid') {
            throw new BillingRequestRejected('Your last checkout is paid and still being confirmed. Try again in a moment.', 409);
        }
    }

    /**
     * Ask where a subscription Razorpay would not cancel stands: over, or still open to payment.
     *
     * @throws BillingRequestRejected
     */
    private function remoteStatus(string $subscriptionId): string
    {
        try {
            $status = $this->client->get("subscriptions/{$subscriptionId}")['status'] ?? null;
        } catch (PaymentGatewayFailed $exception) {
            report($exception);

            return 'open';
        }

        if (in_array($status, ['authenticated', 'active', 'pending'], true)) {
            throw new BillingRequestRejected('Your last checkout is still being confirmed. Try again in a moment.', 409);
        }

        return in_array($status, ['cancelled', 'completed', 'expired'], true) ? 'over' : 'open';
    }

    /**
     * Create a Razorpay order for one payment, and give the modal its options.
     *
     * @throws PaymentGatewayFailed
     */
    public function checkoutOneTime(OneTimeCheckout $checkout): CheckoutSession
    {
        $currency = strtoupper(config()->string('payments.currency'));
        // An order takes one successful payment, so reopening an earlier one can't charge twice.
        $orderId = $checkout->orderId ?? $this->createOrder($checkout, $currency);

        return CheckoutSession::modal(PaymentGateway::Razorpay, $orderId, [
            ...$this->baseOptions($checkout->buyer?->name, $checkout->buyer->email ?? $checkout->workspace->owner?->email, $checkout->description),
            'order_id' => $orderId,
            'amount' => $checkout->amountCents,
            'currency' => $currency,
            'notes' => $checkout->metadata(),
        ]);
    }

    /**
     * Create the order a one-time checkout pays.
     *
     * @throws PaymentGatewayFailed
     */
    private function createOrder(OneTimeCheckout $checkout, string $currency): string
    {
        $order = $this->client->post('orders', [
            'amount' => $checkout->amountCents,
            'currency' => $currency,
            'receipt' => Str::limit("{$checkout->purchase->value}:{$checkout->purchaseId}", 40, ''),
            'notes' => $checkout->metadata(),
        ]);

        return is_string($order['id'] ?? null) ? $order['id'] : '';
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
     * Cancel the trial instead: Razorpay can't bring a charge forward, so the customer subscribes again, paid.
     *
     * @throws PaymentGatewayFailed
     */
    public function endTrial(Subscription $subscription): void
    {
        $this->cancel($subscription);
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
     * Apply the new plan now; Razorpay bills the difference on the next charge, and only for card mandates.
     *
     * An upgrade's extra credits wait for that charge.
     *
     * @throws PaymentGatewayFailed
     * @throws BillingRequestRejected
     */
    public function swap(Subscription $subscription, Plan $plan, BillingInterval $interval): Subscription
    {
        $razorpayPlanId = $plan->gatewayPriceId(PaymentGateway::Razorpay, $interval)
            ?? throw new BillingRequestRejected("Plan [{$plan->slug}] has no Razorpay plan for [{$interval->value}].");

        $from = $subscription->plan;
        $held = $subscription->credits_plan_id
            ?? ($subscription->status !== SubscriptionStatus::Trialing && $from !== null && $plan->credits_monthly > $from->credits_monthly ? $from->id : null);

        $entity = $this->client->patch("subscriptions/{$subscription->gateway_id}", [
            'plan_id' => $razorpayPlanId,
            'quantity' => 1,
            'schedule_change_at' => 'now',
        ]);

        $this->mirror($subscription, $entity, false);
        $subscription->forceFill(['plan_id' => $plan->id, 'interval' => $interval, 'credits_plan_id' => $held])->save();

        return $subscription;
    }

    /** Get nothing: Razorpay can't preview a swap. */
    public function previewSwap(Subscription $subscription, Plan $plan, BillingInterval $interval): ?InvoiceData
    {
        return null;
    }

    /**
     * Get a page of invoices; Razorpay pages by offset, so the cursor is the next offset.
     *
     * @throws PaymentGatewayFailed
     */
    public function invoices(Workspace $workspace, int $perPage, ?string $cursor): InvoicePage
    {
        $customerId = $workspace->billingCustomerId(PaymentGateway::Razorpay);

        if ($customerId === null) {
            return new InvoicePage([], null);
        }

        $skip = is_numeric($cursor) ? (int) $cursor : 0;
        $items = data_get($this->client->list('invoices', ['customer_id' => $customerId, 'skip' => $skip, 'count' => $perPage + 1]), 'items', []);
        $items = is_array($items) ? array_values(array_filter($items, is_array(...))) : [];

        return new InvoicePage(
            array_map($this->invoiceData(...), array_slice($items, 0, $perPage)),
            count($items) > $perPage ? (string) ($skip + $perPage) : null,
        );
    }

    /** Project the next charge from the subscription, since Razorpay has no invoice preview. */
    public function upcomingInvoice(Workspace $workspace): ?InvoiceData
    {
        $subscription = $workspace->activeSubscription();

        if ($subscription?->gateway !== PaymentGateway::Razorpay || $subscription->onGracePeriod() || $subscription->interval === null) {
            return null;
        }

        $amount = $subscription->plan?->priceFor($subscription->interval) ?? 0;
        $due = $subscription->onTrial() ? $subscription->trial_ends_at : $subscription->current_period_ends_at;

        if ($amount <= 0 || $due === null) {
            return null;
        }

        return new InvoiceData(
            gateway: PaymentGateway::Razorpay,
            id: 'upcoming',
            number: null,
            status: 'draft',
            currency: config()->string('payments.currency'),
            description: trim(($subscription->plan->name ?? 'Subscription').' '.$subscription->interval->label()),
            total: $amount,
            subtotal: $amount,
            tax: 0,
            amountDue: $amount,
            date: $due,
            dueDate: $due,
            hostedUrl: null,
            pdfUrl: null,
        );
    }

    /** Find one of the workspace's invoices; another customer's invoice is not found. */
    public function findInvoice(Workspace $workspace, string $invoiceId): ?InvoiceData
    {
        $customerId = $workspace->billingCustomerId(PaymentGateway::Razorpay);

        if ($customerId === null) {
            return null;
        }

        try {
            $invoice = $this->client->get('invoices/'.rawurlencode($invoiceId));
        } catch (PaymentGatewayFailed) {
            return null;
        }

        return ($invoice['customer_id'] ?? null) === $customerId ? $this->invoiceData($invoice) : null;
    }

    /**
     * Add the overage to the live subscription's next charge: Razorpay can't charge a mandate outside its cycle.
     *
     * @throws PaymentGatewayFailed
     * @throws BillingRequestRejected
     * @throws ChargeUnconfirmed
     */
    public function chargeOverage(Workspace $workspace, string $description, int $amountCents, string $reference): string
    {
        $subscription = $workspace->subscriptions()->billable()->latest()->first();

        if ($subscription?->gateway !== PaymentGateway::Razorpay) {
            throw new BillingRequestRejected('This workspace has no Razorpay subscription to add overage to.');
        }

        try {
            $addOn = $this->client->post("subscriptions/{$subscription->gateway_id}/addons", [
                'item' => [
                    'name' => 'Overage credits',
                    'amount' => $amountCents,
                    'currency' => strtoupper(config()->string('payments.currency')),
                    'description' => Str::limit($description, 200, ''),
                ],
                'quantity' => 1,
            ]);
        } catch (PaymentGatewayFailed $exception) {
            $previous = $exception->getPrevious();

            // No answer, or a server error, can follow an add-on that was created.
            if ($previous instanceof ConnectionException || ($previous instanceof RequestException && $previous->response->serverError())) {
                throw new ChargeUnconfirmed(PaymentGateway::Razorpay, $exception->getMessage(), $exception);
            }

            throw $exception;
        }

        return is_string($addOn['id'] ?? null) ? $addOn['id'] : $reference;
    }

    /**
     * Refuse: Razorpay can't discount a live subscription.
     *
     * @throws BillingRequestRejected
     */
    public function applyRetentionDiscount(Subscription $subscription, int $percent, int $months): void
    {
        throw new BillingRequestRejected('Razorpay does not support retention discounts.');
    }

    /**
     * Read a Razorpay invoice.
     *
     * @param  array<array-key, mixed>  $invoice
     */
    private function invoiceData(array $invoice): InvoiceData
    {
        $total = is_numeric($invoice['amount'] ?? null) ? (int) $invoice['amount'] : 0;
        $tax = is_numeric($invoice['tax_amount'] ?? null) ? (int) $invoice['tax_amount'] : 0;
        $issued = $invoice['issued_at'] ?? $invoice['date'] ?? $invoice['created_at'] ?? null;
        $string = fn (string $key): ?string => is_string($invoice[$key] ?? null) && $invoice[$key] !== '' ? $invoice[$key] : null;

        return new InvoiceData(
            gateway: PaymentGateway::Razorpay,
            id: $string('id') ?? '',
            number: $string('invoice_number'),
            status: $string('status') ?? 'issued',
            currency: strtolower($string('currency') ?? config()->string('payments.currency')),
            description: $string('description'),
            total: $total,
            subtotal: $total - $tax,
            tax: $tax,
            amountDue: is_numeric($invoice['amount_due'] ?? null) ? (int) $invoice['amount_due'] : $total,
            date: CarbonImmutable::createFromTimestampUTC(is_numeric($issued) ? (int) $issued : 0),
            dueDate: is_numeric($invoice['expire_by'] ?? null) ? CarbonImmutable::createFromTimestampUTC((int) $invoice['expire_by']) : null,
            hostedUrl: $string('short_url'),
            pdfUrl: null,
        );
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

    /** Get the options Razorpay's checkout modal opens with for a subscription. */
    private function modal(string $subscriptionId, SubscriptionCheckout $checkout): CheckoutSession
    {
        return CheckoutSession::modal(PaymentGateway::Razorpay, $subscriptionId, [
            ...$this->baseOptions($checkout->buyer?->name, $checkout->buyer->email ?? $checkout->workspace->owner?->email, "{$checkout->plan->name} ({$checkout->interval->label()})"),
            'subscription_id' => $subscriptionId,
            'notes' => ['workspace_id' => $checkout->workspace->id, 'plan_id' => $checkout->plan->id],
        ]);
    }

    /**
     * Get the options every Razorpay checkout modal opens with.
     *
     * @return array<string, mixed>
     */
    private function baseOptions(?string $name, ?string $email, string $description): array
    {
        return array_filter([
            'key' => config()->string('payments.gateways.razorpay.key_id', ''),
            'name' => config()->string('payments.gateways.razorpay.checkout.name', ''),
            'description' => $description,
            'prefill' => array_filter(['name' => $name, 'email' => $email]),
            'theme' => array_filter(['color' => config('payments.gateways.razorpay.checkout.theme_color')]),
        ], fn (mixed $value): bool => ! in_array($value, [[], null, ''], true));
    }
}
