<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Growth;

use App\Data\Billing\ReferralPayment;
use App\Enums\Billing\BillingInterval;
use App\Enums\Billing\ReferralTrigger;
use App\Http\Requests\Admin\AdminRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Billing\ReferralProgram;
use App\Services\Billing\Referrals\ReferralSimulator;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\Rule;

/** Try a referral programme without anyone joining. */
final readonly class ReferralSimulationController
{
    public function __construct(private ReferralSimulator $simulator) {}

    /** Show what each of its rules would give for a step, and when. */
    public function store(AdminRequest $request, ReferralProgram $program): JsonResponse
    {
        $request->validate([
            'trigger' => ['required', Rule::enum(ReferralTrigger::class)->except(ReferralTrigger::Manual)],
            'paying_referrals' => ['sometimes', 'integer', 'min:0', 'max:100000'],
            'credits_this_month' => ['sometimes', 'integer', 'min:0'],
            'payment_source' => ['sometimes', Rule::in(['subscription', 'credit_pack', 'lifetime'])],
            'payment_cents' => ['required_with:payment_source', 'integer', 'min:0'],
            'billing_interval' => ['sometimes', 'nullable', Rule::enum(BillingInterval::class)],
            'payment_number' => ['sometimes', 'integer', 'min:1'],
        ]);
        $payment = $request->filled('payment_source') ? new ReferralPayment($request->string('payment_source')->toString(), $request->integer('payment_cents'), $request->enum('billing_interval', BillingInterval::class), $request->integer('payment_number', 1)) : null;

        return ApiResponse::success(['results' => $this->simulator->simulate($program, ReferralTrigger::from($request->string('trigger')->toString()), $request->integer('paying_referrals', 1), $request->integer('credits_this_month'), $payment)]);
    }
}
