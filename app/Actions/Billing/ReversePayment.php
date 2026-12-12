<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Data\Billing\PaymentReversed;
use App\Enums\Billing\CreditPackStatus;
use App\Models\Billing\CreditGrant;
use App\Models\Billing\CreditPack;
use App\Models\Billing\PlanGrant;
use App\Services\Billing\Credits\CreditWallet;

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
    ) {}

    /** Revoke the plan grant and credit grants the payment paid for. */
    public function handle(PaymentReversed $reversal): void
    {
        PlanGrant::query()->where('payment_reference', $reversal->paymentReference)->get()
            ->each(fn (PlanGrant $grant) => $this->revokePlanGrant->handle($grant));

        CreditGrant::query()->where('payment_reference', $reversal->paymentReference)->whereNull('revoked_at')->get()
            ->each(fn (CreditGrant $grant): int => $this->wallet->revoke($grant, $reversal->reason, spentBecomesDebt: true));

        CreditPack::query()->where('payment_reference', $reversal->paymentReference)->update(['status' => CreditPackStatus::Refunded]);
    }
}
