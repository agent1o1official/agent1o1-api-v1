<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Data\Billing\CheckoutSession;
use App\Data\Billing\OneTimeCheckout;
use App\Enums\Billing\Feature;
use App\Enums\Billing\OneTimePurchase;
use App\Enums\Billing\PaymentGateway;
use App\Exceptions\Billing\BillingRequestRejected;
use App\Exceptions\Billing\FeatureNotAvailable;
use App\Exceptions\Billing\PaymentGatewayFailed;
use App\Exceptions\Billing\PaymentsUnavailable;
use App\Models\Auth\User;
use App\Models\Billing\CreditPack;
use App\Models\Billing\CreditPackDefinition;
use App\Models\Workspaces\Workspace;
use App\Services\Billing\Payments\PaymentManager;

/** Start buying a credit pack. */
final readonly class CheckoutCreditPack
{
    public function __construct(
        private PaymentManager $payments,
    ) {}

    /**
     * Record the pending purchase and open its checkout; only plans with credit packs can buy them.
     *
     * @return array{CreditPack, CheckoutSession}
     *
     * @throws FeatureNotAvailable
     * @throws BillingRequestRejected
     * @throws PaymentsUnavailable
     * @throws PaymentGatewayFailed
     */
    public function handle(Workspace $workspace, string $packKey, User $buyer, ?PaymentGateway $gateway = null): array
    {
        if (! ($workspace->currentPlan()?->hasFeature(Feature::CreditPacks) ?? false)) {
            throw new FeatureNotAvailable(Feature::CreditPacks);
        }

        $definition = CreditPackDefinition::query()->where('key', $packKey)->where('is_active', true)->first()
            ?? throw new BillingRequestRejected("There is no credit pack [{$packKey}] on sale.");

        $gateway = $this->payments->forPurchase($gateway);

        $pack = $workspace->creditPacks()->create([
            'purchased_by' => $buyer->id,
            'pack_key' => $definition->key,
            'credits_amount' => $definition->credits,
            'price_cents' => $definition->price_cents,
            'currency' => config()->string('payments.currency'),
            'gateway' => $gateway,
        ]);

        $billingUrl = config()->string('app.frontend_url')."/workspaces/{$workspace->slug}/billing";

        $session = $this->payments->driver($gateway)->checkoutOneTime(new OneTimeCheckout(
            workspace: $workspace,
            purchase: OneTimePurchase::CreditPack,
            purchaseId: $pack->id,
            description: $definition->label,
            amountCents: $definition->price_cents,
            buyer: $buyer,
            successUrl: $billingUrl.'?pack_checkout=success',
            cancelUrl: $billingUrl.'?pack_checkout=cancel',
        ));

        $pack->update(['checkout_reference' => $session->reference]);

        return [$pack, $session];
    }
}
