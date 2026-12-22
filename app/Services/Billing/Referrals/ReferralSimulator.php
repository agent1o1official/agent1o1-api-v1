<?php

declare(strict_types=1);

namespace App\Services\Billing\Referrals;

use App\Data\Billing\ReferralPayment;
use App\Enums\Billing\ReferralRecipient;
use App\Enums\Billing\ReferralRewardStatus;
use App\Enums\Billing\ReferralRewardType;
use App\Enums\Billing\ReferralTrigger;
use App\Models\Billing\ReferralProgram;
use App\Models\Billing\ReferralRule;

/** Say what a programme would give for a step, without giving it. */
final readonly class ReferralSimulator
{
    /**
     * Go through the rules for the step, and for the payment when one is given.
     *
     * @return list<array{rule_id: string, name: string, recipient: string, applies: bool, why_not: ?string, reward: string, credits: ?int, days: ?int, amount_cents: ?int, plan: ?string, status: string, given_after_days: int}>
     */
    public function simulate(ReferralProgram $program, ReferralTrigger $trigger, int $payingReferrals, int $creditsThisMonth, ?ReferralPayment $payment = null): array
    {
        return array_values($program->rules()->with('plan')->where('trigger', $trigger)->orderBy('sort_order')->get()->map(function (ReferralRule $rule) use ($program, $trigger, $payingReferrals, $creditsThisMonth, $payment): array {
            $cap = $rule->recipient === ReferralRecipient::Referrer && $rule->reward === ReferralRewardType::Credits ? $program->monthly_credit_cap : null;
            $credits = $cap === null || $rule->credits === null ? $rule->credits : max(0, min($rule->credits, $cap - $creditsThisMonth));
            $whyNot = match (true) {
                ! $rule->getAttribute('is_active') => 'The rule is switched off.',
                $trigger === ReferralTrigger::Milestone && $payingReferrals < (int) $rule->milestone => "Needs {$rule->milestone} paying people.",
                $payment instanceof ReferralPayment && $trigger->dependsOnPayment() && $trigger !== ReferralTrigger::Milestone && ! $rule->allowsPayment($payment) => 'The payment does not meet its conditions.',
                $cap !== null && $credits === 0 => 'The monthly credit limit is already reached.',
                default => null,
            };

            return [
                'rule_id' => $rule->id,
                'name' => $rule->name,
                'recipient' => $rule->recipient->value,
                'applies' => $whyNot === null,
                'why_not' => $whyNot,
                'reward' => $rule->reward->value,
                'credits' => $credits,
                'days' => $rule->days,
                'amount_cents' => $rule->amount_cents,
                'plan' => $rule->plan?->name,
                'status' => ($program->manual_approval ? ReferralRewardStatus::AwaitingApproval : ReferralRewardStatus::Held)->value,
                'given_after_days' => $program->hold_days,
            ];
        })->all());
    }
}
