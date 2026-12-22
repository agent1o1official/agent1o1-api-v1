<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Data\Billing\CheckoutSession;
use App\Data\Billing\OneTimeCheckout;
use App\Enums\Billing\BillingInterval;
use App\Enums\Billing\OneTimePurchase;
use App\Enums\Billing\PaymentGateway;
use App\Enums\Billing\PlanGrantSource;
use App\Enums\Billing\PlanGrantStatus;
use App\Exceptions\Billing\BillingRequestRejected;
use App\Exceptions\Billing\PaymentGatewayFailed;
use App\Exceptions\Billing\PaymentsUnavailable;
use App\Models\Auth\User;
use App\Models\Billing\Plan;
use App\Models\Billing\PlanGrant;
use App\Models\Billing\PricingCoupon;
use App\Models\Workspaces\Workspace;
use App\Services\Billing\Payments\PaymentManager;
use Illuminate\Support\Facades\Cache;
use LogicException;

/** Start buying a plan for life with one payment. */
final readonly class CheckoutLifetimePlan
{
    public function __construct(
        private PaymentManager $payments,
    ) {}

    /**
     * Record the pending plan grant and open its checkout.
     *
     * @throws BillingRequestRejected
     * @throws PaymentsUnavailable
     * @throws PaymentGatewayFailed
     */
    public function handle(Workspace $workspace, Plan $plan, User $buyer, ?PaymentGateway $gateway = null, bool $returnToOnboarding = false): CheckoutSession
    {
        $gateway = $this->payments->forPurchase($gateway);

        if (! $plan->isSoldOn(BillingInterval::Lifetime, $gateway)) {
            throw new BillingRequestRejected("Plan [{$plan->slug}] is not sold for life through {$gateway->label()}.");
        }

        if (! $plan->is_public) {
            throw new BillingRequestRejected("Plan [{$plan->slug}] is not on sale.");
        }

        if ($workspace->hasRenewingSubscription()) {
            throw new BillingRequestRejected('Cancel your subscription before buying a plan for life, so you are not billed for both.', 409);
        }

        // Comped time on the same plan runs out, so only a grant with no end stands in the way of buying it.
        if ($workspace->planGrants()->active()->whereNull('expires_at')->where('plan_id', $plan->id)->exists()) {
            throw new BillingRequestRejected("This workspace already holds plan [{$plan->slug}] for life.");
        }

        $back = $returnToOnboarding ? config()->string('app.frontend_url').'/onboarding?step=choose_plan&checkout=' : config()->string('app.frontend_url')."/workspaces/{$workspace->slug}/billing?checkout=";

        $session = Cache::lock("billing:checkout:{$workspace->id}", 60)->block(10, function () use ($workspace, $plan, $buyer, $gateway, $back): CheckoutSession {
            $grant = $this->closeEarlierCheckouts($workspace, $plan, $gateway) ?? $workspace->planGrants()->create([
                'plan_id' => $plan->id,
                'purchased_by' => $buyer->id,
                'source' => PlanGrantSource::LifetimePurchase,
                'price_cents' => $plan->price_lifetime,
                'currency' => config()->string('payments.currency'),
                'gateway' => $gateway,
            ]);

            $session = $this->payments->driver($gateway)->checkoutOneTime(new OneTimeCheckout(
                workspace: $workspace,
                purchase: OneTimePurchase::PlanGrant,
                purchaseId: $grant->id,
                description: "{$plan->name} (Lifetime)",
                amountCents: $plan->price_lifetime,
                buyer: $buyer,
                successUrl: $back.'success',
                cancelUrl: $back.'cancel',
                gatewayPriceId: $plan->gatewayPriceId($gateway, BillingInterval::Lifetime),
                allowPromotionCodes: PricingCoupon::query()->where('is_active', true)->exists(),
                orderId: $grant->getAttribute('checkout_reference'),
            ));

            $grant->update(['checkout_reference' => $session->reference]);

            return $session;
        });

        return $session instanceof CheckoutSession ? $session : throw new LogicException('The checkout lock returned no session.');
    }

    /**
     * Close the lifetime checkouts still open, and get the one to reopen instead of closing: a Razorpay order for the same purchase.
     *
     * @throws BillingRequestRejected
     * @throws PaymentGatewayFailed
     */
    private function closeEarlierCheckouts(Workspace $workspace, Plan $plan, PaymentGateway $gateway): ?PlanGrant
    {
        $reusable = null;
        // Delayed payment methods settle within days; an older unpaid checkout no longer holds up a new one.
        $pending = $workspace->planGrants()->where('source', PlanGrantSource::LifetimePurchase)->where('status', PlanGrantStatus::Pending)
            ->whereNotNull('checkout_reference')->where('created_at', '>', now()->subDays(14))->latest()->get();

        foreach ($pending as $grant) {
            if ($grant->gateway === null || ! $this->payments->driver($grant->gateway)->isConfigured()) {
                continue;
            }

            $this->payments->driver($grant->gateway)->closeOneTimeCheckout((string) $grant->getAttribute('checkout_reference'));

            if ($grant->gateway === PaymentGateway::Stripe) {
                $grant->update(['checkout_reference' => null]);
            } elseif ($gateway === PaymentGateway::Razorpay && $grant->getAttribute('plan_id') === $plan->id && $grant->getAttribute('price_cents') === $plan->price_lifetime) {
                $reusable ??= $grant;
            }
        }

        return $reusable;
    }
}
