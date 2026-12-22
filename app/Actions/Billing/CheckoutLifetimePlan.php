<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Data\Billing\CheckoutSession;
use App\Data\Billing\OneTimeCheckout;
use App\Enums\Billing\BillingInterval;
use App\Enums\Billing\OneTimePurchase;
use App\Enums\Billing\PaymentGateway;
use App\Enums\Billing\PlanGrantSource;
use App\Exceptions\Billing\BillingRequestRejected;
use App\Exceptions\Billing\PaymentGatewayFailed;
use App\Exceptions\Billing\PaymentsUnavailable;
use App\Models\Auth\User;
use App\Models\Billing\Plan;
use App\Models\Billing\PricingCoupon;
use App\Models\Workspaces\Workspace;
use App\Services\Billing\Payments\PaymentManager;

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

        if ($workspace->planGrants()->active()->where('plan_id', $plan->id)->exists()) {
            throw new BillingRequestRejected("This workspace already holds plan [{$plan->slug}] for life.");
        }

        $grant = $workspace->planGrants()->create([
            'plan_id' => $plan->id,
            'purchased_by' => $buyer->id,
            'source' => PlanGrantSource::LifetimePurchase,
            'price_cents' => $plan->price_lifetime,
            'currency' => config()->string('payments.currency'),
            'gateway' => $gateway,
        ]);

        $back = $returnToOnboarding ? config()->string('app.frontend_url').'/onboarding?step=choose_plan&checkout=' : config()->string('app.frontend_url')."/workspaces/{$workspace->slug}/billing?checkout=";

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
        ));

        $grant->update(['checkout_reference' => $session->reference]);

        return $session;
    }
}
