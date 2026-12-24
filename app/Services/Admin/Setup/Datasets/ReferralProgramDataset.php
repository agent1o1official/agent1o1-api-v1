<?php

declare(strict_types=1);

namespace App\Services\Admin\Setup\Datasets;

use App\Enums\Admin\SetupOwnership;
use App\Enums\Billing\ReferralOnPlan;
use App\Enums\Billing\ReferralRecipient;
use App\Enums\Billing\ReferralRewardType;
use App\Enums\Billing\ReferralTrigger;
use App\Models\Admin\SetupSync;
use App\Models\Billing\Plan;
use App\Models\Billing\ReferralBlockedDomain;
use App\Models\Billing\ReferralProgram;
use App\Services\Admin\Setup\SetupDatasetBase;

/**
 * The referral programme a fresh install starts with, and the throwaway email services whose sign-ups earn nothing.
 *
 * The programme is made on the first sync only, and only when there is none; after that the admin owns it, so a
 * programme they change or delete stays as they left it.
 */
final class ReferralProgramDataset extends SetupDatasetBase
{
    /** @var list<string> */
    public const array BLOCKED_DOMAINS = [
        'mailinator.com', 'guerrillamail.com', '10minutemail.com', 'tempmail.com',
        'temp-mail.org', 'yopmail.com', 'trashmail.com', 'sharklasers.com',
        'getnada.com', 'dispostable.com', 'maildrop.cc', 'throwawaymail.com',
    ];

    /** Get its key. */
    public function key(): string
    {
        return 'referral-program';
    }

    /** Get its name. */
    public function label(): string
    {
        return 'Referral programme';
    }

    /** Get who owns its rows. */
    public function ownership(): SetupOwnership
    {
        return SetupOwnership::Admin;
    }

    /**
     * Get the keys of the datasets that must be synced first.
     *
     * @return list<string>
     */
    public function dependencies(): array
    {
        return ['plans'];
    }

    /** Get the fewest rows it may have: none, as an admin may delete every programme. */
    public function minimumRows(): int
    {
        return 0;
    }

    /** Count its rows. */
    public function rows(): int
    {
        return ReferralProgram::query()->count();
    }

    /** Block the throwaway domains, and make the programme on a fresh install. */
    public function apply(): void
    {
        foreach (self::BLOCKED_DOMAINS as $domain) {
            ReferralBlockedDomain::query()->firstOrCreate(['domain' => $domain], ['reason' => 'Throwaway email service']);
        }

        if (SetupSync::query()->where('dataset', $this->key())->exists() || ReferralProgram::query()->exists()) {
            return;
        }

        $program = ReferralProgram::query()->create(['name' => 'Default', 'description' => 'Invite friends: they get bonus credits, you get credits and free Pro time.', 'is_active' => true, 'is_default' => true, 'hold_days' => 14, 'monthly_credit_cap' => 10_000, 'max_stacked_plan_days' => 365]);
        $pro = Plan::query()->where('slug', 'pro')->first();
        $rules = [
            ['name' => 'Welcome credits for the new member', 'trigger' => ReferralTrigger::Verified, 'recipient' => ReferralRecipient::Referred, 'reward' => ReferralRewardType::Credits, 'credits' => 500],
            ['name' => 'Credits when your friend gets started', 'trigger' => ReferralTrigger::Activated, 'recipient' => ReferralRecipient::Referrer, 'reward' => ReferralRewardType::Credits, 'credits' => 1000],
        ];

        if ($pro instanceof Plan) {
            $rules = [
                ...$rules,
                ['name' => 'A month of Pro when your friend subscribes', 'trigger' => ReferralTrigger::FirstPayment, 'recipient' => ReferralRecipient::Referrer, 'reward' => ReferralRewardType::PlanTime, 'plan_id' => $pro->id, 'days' => 30, 'if_already_on_plan' => ReferralOnPlan::InvoiceCredit],
                ['name' => 'A free month for the new member on their first payment', 'trigger' => ReferralTrigger::FirstPayment, 'recipient' => ReferralRecipient::Referred, 'reward' => ReferralRewardType::PlanTime, 'plan_id' => $pro->id, 'days' => 30, 'if_already_on_plan' => ReferralOnPlan::InvoiceCredit],
                ...array_map(fn (int $count, int $days): array => ['name' => "{$count} paying referrals", 'trigger' => ReferralTrigger::Milestone, 'recipient' => ReferralRecipient::Referrer, 'reward' => ReferralRewardType::PlanTime, 'plan_id' => $pro->id, 'days' => $days, 'milestone' => $count], [5, 10, 25], [90, 180, 365]),
            ];
        }

        foreach ($rules as $position => $rule) {
            $program->rules()->create([...$rule, 'is_active' => true, 'sort_order' => $position]);
        }
    }
}
