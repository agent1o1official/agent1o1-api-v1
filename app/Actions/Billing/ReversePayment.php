<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Data\Billing\PaymentReversed;
use App\Enums\Billing\CreditPackStatus;
use App\Enums\Billing\PaymentGateway;
use App\Enums\Billing\PlanGrantStatus;
use App\Models\Auth\User;
use App\Models\Billing\BillingCustomer;
use App\Models\Billing\CreditGrant;
use App\Models\Billing\CreditPack;
use App\Models\Billing\PaymentReversal;
use App\Models\Billing\PlanGrant;
use App\Models\Billing\Referral;
use App\Services\Billing\Credits\CreditWallet;
use App\Services\Billing\Referrals\Referrals;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;

/**
 * Take back what a refunded or disputed payment bought.
 *
 * Credits already spent from it become debt: the money went back, but the work was done.
 */
final readonly class ReversePayment
{
    public function __construct(
        private CreditWallet $wallet,
        private RevokePlanGrant $revokePlanGrant,
        private Referrals $referrals,
    ) {}

    /** Revoke the plan grant and credit grants the payment paid for. */
    public function handle(PaymentReversed $reversal): void
    {
        Cache::lock("payment-reference:{$reversal->gateway->value}:{$reversal->paymentReference}", 10)->block(5, fn () => $this->reverse($reversal));
    }

    /** Take back what a full refund paid for, and remember it for a purchase confirmed later; a partial refund leaves the purchase with its buyer. */
    private function reverse(PaymentReversed $reversal): void
    {
        $boughtOnce = PlanGrant::query()->where('payment_reference', $reversal->paymentReference)->exists()
            || CreditPack::query()->where('payment_reference', $reversal->paymentReference)->exists();

        if (! $reversal->partial) {
            $this->takeBack($reversal);
        }

        if (! $reversal->partial && ! $boughtOnce) {
            PaymentReversal::query()->firstOrCreate(
                ['gateway' => $reversal->gateway, 'payment_reference' => $reversal->paymentReference],
                ['customer_id' => $reversal->customerId, 'reason' => $reversal->reason, 'partial' => false],
            );
        }

        if (! $boughtOnce && $reversal->customerId !== null && ! $this->hasUnconfirmedPurchase($reversal->gateway, $reversal->customerId)) {
            $this->markReferralRefunded($reversal, $reversal->customerId);
        }
    }

    /** Revoke the plan grants, credit grants and packs the payment paid for. */
    private function takeBack(PaymentReversed $reversal): void
    {
        PlanGrant::query()->where('payment_reference', $reversal->paymentReference)->get()
            ->each(fn (PlanGrant $grant) => $this->revokePlanGrant->handle($grant));

        CreditGrant::query()->where('payment_reference', $reversal->paymentReference)->whereNull('revoked_at')->get()
            ->each(fn (CreditGrant $grant): int => $this->wallet->revoke($grant, $reversal->reason, spentBecomesDebt: true));

        CreditPack::query()->where('payment_reference', $reversal->paymentReference)->update(['status' => CreditPackStatus::Refunded]);
    }

    /** Determine if the customer has a purchase still waiting for its payment confirmation, which the refund may belong to. */
    private function hasUnconfirmedPurchase(PaymentGateway $gateway, string $customerId): bool
    {
        $workspaceId = BillingCustomer::query()->where('gateway', $gateway)->where('gateway_customer_id', $customerId)->value('workspace_id');

        if ($workspaceId === null) {
            return false;
        }

        // An abandoned checkout stays pending for good, so only a recent one can still be confirmed.
        $since = now()->subDays(10);

        return CreditPack::query()->where('workspace_id', $workspaceId)->where('gateway', $gateway)->where('status', CreditPackStatus::Pending)->whereNull('payment_reference')->where('created_at', '>=', $since)->exists()
            || PlanGrant::query()->where('workspace_id', $workspaceId)->where('gateway', $gateway)->where('status', PlanGrantStatus::Pending)->whereNull('payment_reference')->where('created_at', '>=', $since)->exists();
    }

    /** Note a refunded subscription payment on the referral of who owned the workspace when it was paid, and take back what it earned, so nobody is rewarded for it; a partial refund only counts where the programme says so. */
    private function markReferralRefunded(PaymentReversed $reversal, string $customerId): void
    {
        $workspace = BillingCustomer::query()->where('gateway', $reversal->gateway)->where('gateway_customer_id', $customerId)->first()?->workspace;
        $payer = User::query()->find($workspace?->ownerIdAt($reversal->paidAt));

        if (! $payer instanceof User) {
            return;
        }

        $marked = Referral::query()->where('referred_id', $payer->id)
            ->when($reversal->partial, fn (Builder $query): Builder => $query->whereHas('program', fn (Builder $program): Builder => $program->where('revoke_on_partial_refund', true)))
            ->update(['refunded_at' => now()]);

        if ($marked > 0) {
            $this->referrals->withdrawRefundedFor($payer);
        }
    }
}
