<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Enums\Billing\ReferralActivation;
use App\Models\Billing\ReferralProgram;
use Illuminate\Validation\Rule;
use Override;

/** Validate a referral programme's dates, hold and limits. */
final class ReferralProgramRequest extends AdminRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    #[Override]
    public function rules(): array
    {
        return [
            'name' => [$this->route('program') instanceof ReferralProgram ? 'sometimes' : 'required', 'string', 'max:120'],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'is_active' => ['sometimes', 'boolean:strict'],
            'is_default' => ['sometimes', 'boolean:strict'],
            'starts_at' => ['sometimes', 'nullable', 'date'],
            'ends_at' => ['sometimes', 'nullable', 'date', 'after:starts_at'],
            'claim_hours' => ['sometimes', 'integer', 'min:1', 'max:720'],
            'hold_days' => ['sometimes', 'integer', 'min:0', 'max:180'],
            'manual_approval' => ['sometimes', 'boolean:strict'],
            'monthly_credit_cap' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'monthly_referral_limit' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'min_account_age_days' => ['sometimes', 'integer', 'min:0', 'max:365'],
            'block_same_domain' => ['sometimes', 'boolean:strict'],
            'allow_custom_codes' => ['sometimes', 'boolean:strict'],
            'network_daily_limit' => ['sometimes', 'integer', 'min:1', 'max:1000'],
            'network_window_hours' => ['sometimes', 'integer', 'min:1', 'max:720'],
            'block_disposable_email' => ['sometimes', 'boolean:strict'],
            'block_shared_workspace' => ['sometimes', 'boolean:strict'],
            'block_shared_card' => ['sometimes', 'boolean:strict'],
            'velocity_alert_per_hour' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:100000'],
            'activation_work' => ['sometimes', Rule::enum(ReferralActivation::class)],
            'activation_min_count' => ['sometimes', 'integer', 'min:1', 'max:1000'],
            'activation_window_days' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:365'],
            'attribution_window_days' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:365'],
            'referrer_plan_ids' => ['sometimes', 'nullable', 'array', 'max:50'],
            'referrer_plan_ids.*' => ['uuid', 'distinct', Rule::exists('plans', 'id')],
            'max_stacked_plan_days' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:3650'],
            'revoke_on_partial_refund' => ['sometimes', 'boolean:strict'],
            'require_verified_email' => ['sometimes', 'boolean:strict'],
        ];
    }
}
