<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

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
            'amount_cents' => [Rule::requiredIf($new && $this->input('reward') === ReferralRewardType::InvoiceCredit->value), 'nullable', 'integer', 'min:1', 'max:100000'],
            'days' => [Rule::requiredIf($new && in_array($this->input('reward'), [ReferralRewardType::PlanTime->value, ReferralRewardType::TrialDays->value], true)), 'nullable', 'integer', 'min:1', 'max:365'],
            'milestone' => [Rule::requiredIf($new && $this->input('trigger') === ReferralTrigger::Milestone->value), 'nullable', 'integer', 'min:1', 'max:10000'],
            'max_per_person' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:1000'],
        ];
    }
}
