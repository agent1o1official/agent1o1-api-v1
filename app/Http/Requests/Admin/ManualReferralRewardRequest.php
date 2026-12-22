<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Enums\Billing\ReferralRewardType;
use App\Models\Workspaces\WorkspaceMember;
use App\Services\Admin\Growth\ReferralFields;
use Illuminate\Validation\Validator;
use Override;

/** Validate a referral reward given by hand: who gets it, what it is, and optionally the workspace it lands in, which they must belong to. */
final class ManualReferralRewardRequest extends StepUpRequest
{
    /** Treat a reward with no type as credits, the one kind given by hand before types could be chosen. */
    protected function prepareForValidation(): void
    {
        if (! $this->filled('reward_type')) {
            $this->merge(['reward_type' => ReferralRewardType::Credits->value]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    #[Override]
    public function rules(): array
    {
        return [
            ...parent::rules(),
            ...ReferralFields::reward(),
        ];
    }

    /**
     * Get the checks that run after validation.
     *
     * @return list<callable(Validator): void>
     */
    #[Override]
    public function after(): array
    {
        return [$this->requireMembership(...), ...parent::after()];
    }

    /** Get what is given. */
    public function rewardType(): ReferralRewardType
    {
        return $this->enum('reward_type', ReferralRewardType::class) ?? ReferralRewardType::Credits;
    }

    /**
     * Get the reward's own columns for its type.
     *
     * @return array{credits?: int, plan_id?: string, days?: int, amount_cents?: int}
     */
    public function rewardValues(): array
    {
        return match ($this->rewardType()) {
            ReferralRewardType::Credits => ['credits' => $this->integer('credits')],
            ReferralRewardType::PlanTime => ['plan_id' => $this->string('plan_id')->toString(), 'days' => $this->integer('duration_days')],
            ReferralRewardType::InvoiceCredit => ['amount_cents' => $this->integer('amount_cents')],
            ReferralRewardType::TrialDays => ['days' => $this->integer('trial_days')],
        };
    }

    /** Add an error when the chosen workspace is not one the person belongs to. */
    private function requireMembership(Validator $validator): void
    {
        if ($validator->errors()->isNotEmpty() || ! $this->filled('workspace_id')) {
            return;
        }

        if (! WorkspaceMember::query()->where('workspace_id', $this->string('workspace_id')->toString())->where('user_id', $this->string('user_id')->toString())->exists()) {
            $validator->errors()->add('workspace_id', 'The user is not a member of that workspace.');
        }
    }
}
