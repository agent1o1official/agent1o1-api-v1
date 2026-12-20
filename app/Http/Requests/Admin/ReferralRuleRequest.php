<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Enums\Billing\ReferralOnPlan;
use App\Enums\Billing\ReferralRecipient;
use App\Enums\Billing\ReferralRewardType;
use App\Enums\Billing\ReferralTrigger;
use App\Models\Billing\ReferralRule;
use Illuminate\Validation\Rule;
use Override;

/** Validate a referral rule: what earns it, who gets it, and what it gives. */
final class ReferralRuleRequest extends AdminRequest
{
    /**
     * Get the validation rules that apply to the request; what a rule rewards is fixed once it exists.
     *
     * @return array<string, mixed>
     */
    #[Override]
    public function rules(): array
    {
        $new = ! $this->route('rule') instanceof ReferralRule;

        return [
            'name' => [$new ? 'required' : 'sometimes', 'string', 'max:120'],
            'is_active' => ['sometimes', 'boolean:strict'],
            'trigger' => [$new ? 'required' : 'prohibited', Rule::enum(ReferralTrigger::class)->except(ReferralTrigger::Manual)],
            'recipient' => [$new ? 'required' : 'prohibited', Rule::enum(ReferralRecipient::class), Rule::when($this->input('trigger') === ReferralTrigger::Milestone->value, ['in:referrer'])],
            'reward' => [$new ? 'required' : 'prohibited', Rule::enum(ReferralRewardType::class)],
            'credits' => [Rule::requiredIf($new && $this->input('reward') === ReferralRewardType::Credits->value), 'nullable', 'integer', 'min:1', 'max:1000000'],
            'plan_id' => [Rule::requiredIf($new && $this->input('reward') === ReferralRewardType::PlanTime->value), 'nullable', 'uuid', 'exists:plans,id'],
            'amount_cents' => [Rule::requiredIf($new && $this->input('reward') === ReferralRewardType::InvoiceCredit->value && $this->input('amount_percent') === null), 'nullable', 'integer', 'min:1', 'max:100000'],
            'amount_percent' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:100'],
            'days' => [Rule::requiredIf($new && in_array($this->input('reward'), [ReferralRewardType::PlanTime->value, ReferralRewardType::TrialDays->value], true)), 'nullable', 'integer', 'min:1', 'max:365'],
            'milestone' => [Rule::requiredIf($new && $this->input('trigger') === ReferralTrigger::Milestone->value), 'nullable', 'integer', 'min:1', 'max:10000'],
            'max_per_person' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:1000'],
            'hold_days' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:365'],
            'if_already_on_plan' => ['sometimes', Rule::enum(ReferralOnPlan::class)],
            'fallback_credits' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:1000000'],
            'conditions' => ['sometimes', 'nullable', 'array:plan_slugs,payment_sources'],
            'conditions.payment_sources' => ['sometimes', 'list'],
            'conditions.payment_sources.*' => ['string', 'distinct', Rule::in(['subscription', 'credit_pack', 'lifetime'])],
            'conditions.plan_slugs' => ['sometimes', 'list'],
            'conditions.plan_slugs.*' => ['string', 'exists:plans,slug'],
            'starts_at' => ['sometimes', 'nullable', 'date'],
            'ends_at' => ['sometimes', 'nullable', 'date', 'after:starts_at'],
        ];
    }
}
