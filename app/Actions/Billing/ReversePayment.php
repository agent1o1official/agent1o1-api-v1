<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Data\Billing\PaymentReversed;
use App\Enums\Billing\CreditPackStatus;
use App\Enums\Billing\PaymentGateway;
use App\Models\Auth\User;
use App\Models\Billing\BillingCustomer;
use App\Models\Billing\CreditGrant;
use App\Models\Billing\CreditPack;
use App\Models\Billing\PlanGrant;
use App\Models\Billing\Referral;
use App\Services\Billing\Credits\CreditWallet;
use App\Services\Billing\Referrals\Referrals;
use Illuminate\Database\Eloquent\Builder;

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
        $planGrants = PlanGrant::query()->where('payment_reference', $reversal->paymentReference)->get()
            ->each(fn (PlanGrant $grant) => $this->revokePlanGrant->handle($grant));

        CreditGrant::query()->where('payment_reference', $reversal->paymentReference)->whereNull('revoked_at')->get()
            ->each(fn (CreditGrant $grant): int => $this->wallet->revoke($grant, $reversal->reason, spentBecomesDebt: true));

        $packs = CreditPack::query()->where('payment_reference', $reversal->paymentReference)->update(['status' => CreditPackStatus::Refunded]);

        if ($planGrants->isEmpty() && $packs === 0 && $reversal->customerId !== null) {
            $this->markReferralRefunded($reversal->gateway, $reversal->customerId, $reversal->partial);
        }
    }

    /** Note a refunded subscription payment on the payer's referral and take back what it earned, so nobody is rewarded for it; a partial refund only counts where the programme says so. */
    private function markReferralRefunded(PaymentGateway $gateway, string $customerId, bool $partial): void
    {
        $workspace = BillingCustomer::query()->where('gateway', $gateway)->where('gateway_customer_id', $customerId)->first()?->workspace;

        if ($workspace === null) {
            return;
        }

        $marked = Referral::query()->where('referred_id', $workspace->owner_id)
            ->when($partial, fn (Builder $query): Builder => $query->whereHas('program', fn (Builder $program): Builder => $program->where('revoke_on_partial_refund', true)))
            ->update(['refunded_at' => now()]);

        if ($marked > 0 && $workspace->owner instanceof User) {
            $this->referrals->withdrawRefundedFor($workspace->owner);
        }
    }
}
