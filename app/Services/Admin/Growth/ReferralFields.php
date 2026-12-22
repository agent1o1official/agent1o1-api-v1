<?php

declare(strict_types=1);

namespace App\Services\Admin\Growth;

use App\Enums\Billing\BillingInterval;
use App\Enums\Billing\ReferralActivation;
use App\Enums\Billing\ReferralOnPlan;
use App\Enums\Billing\ReferralRecipient;
use App\Enums\Billing\ReferralRewardType;
use App\Enums\Billing\ReferralTrigger;
use App\Models\Billing\ReferralProgram;
use App\Services\Billing\Referrals\ReferralCodes;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** The rules for what an operator may set on referrals, shared by the admin panel's requests and the command line. */
final class ReferralFields
{
    /**
     * Get the rules for a programme's own fields.
     *
     * @return array<string, mixed>
     */
    public static function program(bool $isNew): array
    {
        return [
            'name' => [$isNew ? 'required' : 'sometimes', 'string', 'max:120'],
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

    /**
     * Get the rules for a rule's own fields; some depend on what it rewards.
     *
     * @return array<string, mixed>
     */
    public static function rule(bool $isNew, mixed $trigger, mixed $reward, bool $hasPercent): array
    {
        return [
            'name' => [$isNew ? 'required' : 'sometimes', 'string', 'max:120'],
            'is_active' => ['sometimes', 'boolean:strict'],
            'trigger' => [$isNew ? 'required' : 'prohibited', Rule::enum(ReferralTrigger::class)->except(ReferralTrigger::Manual)],
            'recipient' => [$isNew ? 'required' : 'prohibited', Rule::enum(ReferralRecipient::class), Rule::when($trigger === ReferralTrigger::Milestone->value, ['in:referrer'])],
            'reward' => [$isNew ? 'required' : 'prohibited', Rule::enum(ReferralRewardType::class)],
            'credits' => [Rule::requiredIf($isNew && $reward === ReferralRewardType::Credits->value), 'nullable', 'integer', 'min:1', 'max:1000000'],
            'plan_id' => [Rule::requiredIf($isNew && $reward === ReferralRewardType::PlanTime->value), 'nullable', 'uuid', 'exists:plans,id'],
            'amount_cents' => [Rule::requiredIf($isNew && $reward === ReferralRewardType::InvoiceCredit->value && ! $hasPercent), 'nullable', 'integer', 'min:1', 'max:100000'],
            'amount_percent' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:100'],
            'days' => [Rule::requiredIf($isNew && in_array($reward, [ReferralRewardType::PlanTime->value, ReferralRewardType::TrialDays->value], true)), 'nullable', 'integer', 'min:1', 'max:365'],
            'milestone' => [Rule::requiredIf($isNew && $trigger === ReferralTrigger::Milestone->value), 'nullable', 'integer', 'min:1', 'max:10000'],
            'max_per_person' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:1000'],
            'hold_days' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:365'],
            'if_already_on_plan' => ['sometimes', Rule::enum(ReferralOnPlan::class)],
            'fallback_credits' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:1000000'],
            'conditions' => ['sometimes', 'nullable', 'array:plan_slugs,payment_sources,billing_intervals,min_payment_cents,nth_payment_min,nth_payment_max'],
            'conditions.payment_sources' => ['sometimes', 'list'],
            'conditions.payment_sources.*' => ['string', 'distinct', Rule::in(['subscription', 'credit_pack', 'lifetime'])],
            'conditions.billing_intervals' => ['sometimes', 'list'],
            'conditions.billing_intervals.*' => ['distinct', Rule::enum(BillingInterval::class)],
            'conditions.min_payment_cents' => ['sometimes', 'integer', 'min:0'],
            'conditions.nth_payment_min' => ['sometimes', 'integer', 'min:1'],
            'conditions.nth_payment_max' => ['sometimes', 'integer', 'min:1'],
            'conditions.plan_slugs' => ['sometimes', 'list'],
            'conditions.plan_slugs.*' => ['string', 'exists:plans,slug'],
            'starts_at' => ['sometimes', 'nullable', 'date'],
            'ends_at' => ['sometimes', 'nullable', 'date', 'after:starts_at'],
        ];
    }

    /**
     * Get the rules for the reward itself.
     *
     * @return array<string, mixed>
     */
    public static function reward(): array
    {
        return [
            'user_id' => ['required', 'uuid', Rule::exists('users', 'id')],
            'workspace_id' => ['sometimes', 'nullable', 'uuid', Rule::exists('workspaces', 'id')->whereNull('deleted_at')],
            'reward_type' => ['required', Rule::enum(ReferralRewardType::class)],
            'credits' => ['exclude_unless:reward_type,'.ReferralRewardType::Credits->value, 'required', 'integer', 'min:1', 'max:'.config()->integer('super_admin_security.limits.credit_grant_max')],
            'plan_id' => ['exclude_unless:reward_type,'.ReferralRewardType::PlanTime->value, 'required', 'uuid', Rule::exists('plans', 'id')],
            'duration_days' => ['exclude_unless:reward_type,'.ReferralRewardType::PlanTime->value, 'required', 'integer', 'min:1', 'max:3650'],
            'amount_cents' => ['exclude_unless:reward_type,'.ReferralRewardType::InvoiceCredit->value, 'required', 'integer', 'min:1', 'max:100000000'],
            'trial_days' => ['exclude_unless:reward_type,'.ReferralRewardType::TrialDays->value, 'required', 'integer', 'min:1', 'max:365'],
        ];
    }

    /**
     * Get the rules for the code's own fields.
     *
     * @return array<string, mixed>
     */
    public static function code(): array
    {
        return [
            'code' => ['sometimes', 'string', 'regex:'.ReferralCodes::PATTERN],
            'is_active' => ['sometimes', 'boolean:strict'],
            'program_id' => ['sometimes', 'nullable', 'uuid', Rule::exists((new ReferralProgram)->getTable(), 'id')],
            'max_uses' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'expires_at' => ['sometimes', 'nullable', 'date'],
            'rule_multiplier' => ['sometimes', 'numeric', 'min:0', 'max:100'],
        ];
    }

    /**
     * Get the rules for a blocked domain.
     *
     * @return array<string, mixed>
     */
    public static function blockedDomain(): array
    {
        return [
            'domain' => ['required', 'string', 'max:253', 'regex:/^([a-z0-9-]+\.)+[a-z]{2,}$/', 'unique:referral_blocked_domains,domain'],
            'reason' => ['nullable', 'string', 'max:250'],
        ];
    }

    /** Get the domain in what was typed. */
    public static function domain(string $domain): string
    {
        return Str::lower(Str::after(trim($domain), '@'));
    }
}
