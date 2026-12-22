<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Data\Billing\OneTimePayment;
use App\Enums\Billing\CreditPackStatus;
use App\Enums\Billing\OneTimePurchase;
use App\Enums\Billing\PlanGrantStatus;
use App\Models\Billing\BillingCustomer;
use App\Models\Billing\CreditPack;
use App\Models\Billing\PaymentReversal;
use App\Models\Billing\PlanGrant;
use Illuminate\Support\Facades\Cache;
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

        // One gateway customer can pay for several workspaces, but is only ever on file for one.
        if ($payment->customerId !== null && BillingCustomer::query()->where('gateway', $payment->gateway)->where('gateway_customer_id', $payment->customerId)->doesntExist()) {
            BillingCustomer::query()->firstOrCreate(
                ['workspace_id' => $purchase->workspace_id, 'gateway' => $payment->gateway],
                ['gateway_customer_id' => $payment->customerId],
            );
        }

        $reference = $payment->paymentReference;

        if ($reference === null) {
            $this->settle($purchase, $payment, reversed: false);

            return;
        }

        Cache::lock("payment-reference:{$payment->gateway->value}:{$reference}", 10)->block(5, function () use ($purchase, $payment, $reference): void {
            // A refund or another confirmation may have changed the purchase while this one waited for the lock.
            $purchase->refresh();

            $reversed = PaymentReversal::query()->where('gateway', $payment->gateway)->where('payment_reference', $reference)->exists();

            $this->settle($purchase, $payment, $reversed);
        });
    }

    /** Save the payment on the purchase, then activate it, or close it when the payment was refunded before it was confirmed. */
    private function settle(CreditPack|PlanGrant $purchase, OneTimePayment $payment, bool $reversed): void
    {
        $purchase->forceFill(array_filter([
            'gateway' => $payment->gateway,
            'payment_reference' => $payment->paymentReference,
            'checkout_reference' => $purchase->checkout_reference ?? $payment->checkoutReference,
        ]))->save();

        match (true) {
            $purchase instanceof CreditPack && ($reversed || $purchase->status === CreditPackStatus::Refunded) => $purchase->update(['status' => CreditPackStatus::Refunded]),
            $purchase instanceof PlanGrant && ($reversed || $purchase->status === PlanGrantStatus::Revoked) => $purchase->update(['status' => PlanGrantStatus::Revoked]),
            $purchase instanceof CreditPack => $this->activateCreditPack->handle($purchase),
            default => $this->activatePlanGrant->handle($purchase),
        };
    }
}
