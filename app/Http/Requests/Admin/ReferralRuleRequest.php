<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Models\Billing\ReferralRule;
use App\Services\Admin\Growth\ReferralFields;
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
        return ReferralFields::rule(! $this->route('rule') instanceof ReferralRule, $this->input('trigger'), $this->input('reward'), hasPercent: $this->input('amount_percent') !== null);
    }
}
