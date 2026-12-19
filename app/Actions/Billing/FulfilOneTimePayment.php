<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Data\Billing\OneTimePayment;
use App\Enums\Billing\OneTimePurchase;
use App\Models\Billing\BillingCustomer;
use App\Models\Billing\CreditPack;
use App\Models\Billing\PlanGrant;
use Illuminate\Support\Facades\Log;

/** Hand over what a one-time payment bought: a credit pack's credits, or a lifetime plan. */
final readonly class FulfilOneTimePayment
{
    public function __construct(
        private ActivateCreditPack $activateCreditPack,
        private ActivatePlanGrant $activatePlanGrant,
    ) {}

    /** Record the payment on the purchase and activate it; an unknown purchase is logged and skipped. */
    public function handle(OneTimePayment $payment): void
    {
        $purchase = match ($payment->purchase) {
            OneTimePurchase::CreditPack => CreditPack::query()->find($payment->purchaseId),
            OneTimePurchase::PlanGrant => PlanGrant::query()->find($payment->purchaseId),
        };

        if ($purchase === null) {
            Log::warning('Billing webhook for an unknown purchase', ['purchase' => $payment->purchase->value, 'id' => $payment->purchaseId]);

            return;
        }

        if ($payment->customerId !== null) {
            BillingCustomer::query()->firstOrCreate(
                ['workspace_id' => $purchase->workspace_id, 'gateway' => $payment->gateway],
                ['gateway_customer_id' => $payment->customerId],
            );
        }

        $purchase->forceFill(array_filter([
            'gateway' => $payment->gateway,
            'payment_reference' => $payment->paymentReference,
            'checkout_reference' => $purchase->checkout_reference ?? $payment->checkoutReference,
        ]))->save();

        match (true) {
            $purchase instanceof CreditPack => $this->activateCreditPack->handle($purchase),
            $purchase instanceof PlanGrant => $this->activatePlanGrant->handle($purchase),
        };
    }
}
