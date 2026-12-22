<?php

declare(strict_types=1);

namespace App\Contracts\Billing;

use App\Data\Billing\CheckoutSession;
use App\Data\Billing\GatewayCapabilities;
use App\Data\Billing\InvoiceData;
use App\Data\Billing\InvoicePage;
use App\Data\Billing\OneTimeCheckout;
use App\Data\Billing\SubscriptionCheckout;
use App\Enums\Billing\BillingInterval;
use App\Enums\Billing\PaymentGateway;
use App\Models\Billing\Plan;
use App\Models\Billing\Subscription;
use App\Models\Workspaces\Workspace;

/** A payment gateway: Stripe or Razorpay. */
interface PaymentDriver
{
    /** Get which gateway this is. */
    public function gateway(): PaymentGateway;

    /** Determine whether its keys are present on this server. */
    public function isConfigured(): bool;

    /** Get what it can do beyond taking a payment. */
    public function capabilities(): GatewayCapabilities;

    /** Start a subscription checkout. */
    public function checkoutSubscription(SubscriptionCheckout $checkout): CheckoutSession;

    /** Stop an unfinished subscription checkout from being paid, before another one is opened. */
    public function abandonCheckout(Workspace $workspace): void;

    /** Close an earlier one-payment checkout where the gateway can; one already paid is refused. */
    public function closeOneTimeCheckout(string $reference): void;

    /** Start a checkout for one payment. */
    public function checkoutOneTime(OneTimeCheckout $checkout): CheckoutSession;

    /** End a trial now so the first full charge is taken: used when a trial's card fails the checks. */
    public function endTrial(Subscription $subscription): void;

    /** Schedule the subscription to end with its paid period. */
    public function cancel(Subscription $subscription): Subscription;

    /** Undo a scheduled cancellation while the paid period runs. */
    public function resume(Subscription $subscription): Subscription;

    /** Re-read the subscription from the gateway and mirror it locally. */
    public function syncSubscription(Subscription $subscription): Subscription;

    /** Move a live subscription onto another plan or interval. */
    public function swap(Subscription $subscription, Plan $plan, BillingInterval $interval): Subscription;

    /** Get the prorated invoice a swap would produce, or null when the gateway can't preview one. */
    public function previewSwap(Subscription $subscription, Plan $plan, BillingInterval $interval): ?InvoiceData;

    /** Get a page of the workspace's invoices, newest first. */
    public function invoices(Workspace $workspace, int $perPage, ?string $cursor): InvoicePage;

    /** Get the next charge, or null when nothing will be billed again. */
    public function upcomingInvoice(Workspace $workspace): ?InvoiceData;

    /** Find one of the workspace's invoices; another customer's invoice is not found. */
    public function findInvoice(Workspace $workspace, string $invoiceId): ?InvoiceData;

    /** Charge the workspace a one-off amount for overage now, and get the invoice or add-on id. */
    public function chargeOverage(Workspace $workspace, string $description, int $amountCents, string $reference): string;

    /** Give a live subscription a percent off for some months, keeping any discount it already has. */
    public function applyRetentionDiscount(Subscription $subscription, int $percent, int $months): void;

    /** Get a one-time link to the gateway's self-service billing page. */
    public function billingPortalUrl(Workspace $workspace, string $returnUrl): string;
}
