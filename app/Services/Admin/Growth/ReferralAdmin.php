<?php

declare(strict_types=1);

namespace App\Services\Admin\Growth;

use App\Actions\Billing\ReorderReferralRules;
use App\Enums\Billing\ReferralRewardStatus;
use App\Enums\Billing\ReferralRewardType;
use App\Enums\Billing\ReferralStatus;
use App\Enums\Billing\ReferralTrigger;
use App\Exceptions\Admin\AdminRefused;
use App\Exceptions\Billing\ReferralRefused;
use App\Models\Admin\SuperAdmin;
use App\Models\Billing\Referral;
use App\Models\Billing\ReferralBlockedDomain;
use App\Models\Billing\ReferralCode;
use App\Models\Billing\ReferralProgram;
use App\Models\Billing\ReferralReward;
use App\Models\Billing\ReferralRule;
use App\Services\Admin\Audit\AdminAudit;
use App\Services\Billing\Referrals\ReferralCodes;
use App\Services\Billing\Referrals\ReferralRewards;
use App\Services\Billing\Referrals\Referrals;
use Illuminate\Support\Str;

/**
 * Every change an operator makes to referrals, each kept in the audit log; the admin panel and the command line both go through here.
 *
 * With no super admin given, the log names the command line.
 */
final readonly class ReferralAdmin
{
    public function __construct(
        private AdminAudit $audit,
        private Referrals $referrals,
        private ReferralCodes $codes,
        private ReferralRewards $rewards,
        private ReorderReferralRules $reorder,
    ) {}

    /**
     * Make a programme.
     *
     * @param  array<string, mixed>  $fields
     */
    public function createProgram(?SuperAdmin $actor, array $fields): ReferralProgram
    {
        $program = ReferralProgram::query()->create($fields);
        $this->audit->record($actor, 'referrals.program.created', $program, null, $program->only(['name', 'is_active', 'hold_days']));

        return $program->refresh();
    }

    /**
     * Change a programme.
     *
     * @param  array<string, mixed>  $fields
     */
    public function updateProgram(?SuperAdmin $actor, ReferralProgram $program, array $fields): void
    {
        $original = $program->getAttributes();
        $program->update($fields);
        $this->audit->recordChanges($actor, 'referrals.program.updated', $program, $original);
    }

    /**
     * Delete a programme nobody joined through; switch the others off instead.
     *
     * @throws AdminRefused
     */
    public function deleteProgram(?SuperAdmin $actor, ReferralProgram $program, string $reason): void
    {
        if (Referral::query()->where('program_id', $program->id)->exists()) {
            throw new AdminRefused('People joined through this programme. Switch it off instead.', 409);
        }

        $this->audit->record($actor, 'referrals.program.deleted', $program, $program->only(['name']), null, $reason);
        $program->delete();
    }

    /** Copy a programme with its rules, switched off, to change and start later. */
    public function copyProgram(?SuperAdmin $actor, ReferralProgram $program): ReferralProgram
    {
        $copy = $program->replicate()->fill(['name' => Str::limit($program->name, 110, '').' (copy)', 'is_active' => false, 'is_default' => false]);
        $copy->save();
        $program->rules()->get()->each(fn (ReferralRule $rule): bool => $rule->replicate()->fill(['program_id' => $copy->id])->save());
        $this->audit->record($actor, 'referrals.program.copied', $copy, null, ['from' => $program->id, 'name' => $copy->name]);

        return $copy;
    }

    /** Make a programme the default; the one that was stops being it. */
    public function makeDefault(?SuperAdmin $actor, ReferralProgram $program, string $reason): void
    {
        $previous = ReferralProgram::query()->where('is_default', true)->value('id');
        $program->update(['is_default' => true]);
        $this->audit->record($actor, 'referrals.program.made_default', $program, ['default' => $previous], ['default' => $program->id], $reason);
    }

    /**
     * Add a rule to a programme.
     *
     * @param  array<string, mixed>  $fields
     */
    public function createRule(?SuperAdmin $actor, ReferralProgram $program, array $fields): ReferralRule
    {
        $rule = $program->rules()->create($fields);
        $this->audit->record($actor, 'referrals.rule.created', $rule, null, $rule->only(['name', 'trigger', 'recipient', 'reward', 'credits', 'days']));

        return $rule->refresh();
    }

    /**
     * Change a rule; rewards already earned keep their values.
     *
     * @param  array<string, mixed>  $fields
     */
    public function updateRule(?SuperAdmin $actor, ReferralRule $rule, array $fields): void
    {
        $original = $rule->getAttributes();
        $rule->update($fields);
        $this->audit->recordChanges($actor, 'referrals.rule.updated', $rule, $original);
    }

    /** Remove a rule. */
    public function deleteRule(?SuperAdmin $actor, ReferralRule $rule): void
    {
        $this->audit->record($actor, 'referrals.rule.deleted', $rule, $rule->only(['name', 'trigger', 'reward']));
        $rule->delete();
    }

    /** Switch a rule on or off, getting whether it is on now. */
    public function toggleRule(?SuperAdmin $actor, ReferralRule $rule): bool
    {
        $isActive = $rule->getAttribute('is_active') !== true;
        $rule->update(['is_active' => $isActive]);
        $this->audit->record($actor, 'referrals.rule.toggled', $rule, null, ['is_active' => $isActive]);

        return $isActive;
    }

    /**
     * Put a programme's rules in the order they are checked; every rule must be listed once.
     *
     * @param  list<string>  $ruleIds
     *
     * @throws AdminRefused
     */
    public function reorderRules(?SuperAdmin $actor, ReferralProgram $program, array $ruleIds): void
    {
        $current = $program->rules()->get(['id'])->map(fn (ReferralRule $rule): string => $rule->id)->sort()->values()->all();

        if ($current !== collect($ruleIds)->sort()->values()->all()) {
            throw new AdminRefused('List every rule of this programme once.', 422);
        }

        $this->reorder->handle($program, $ruleIds);
        $this->audit->record($actor, 'referrals.rules.reordered', $program, null, ['rule_ids' => $ruleIds]);
    }

    /**
     * Change someone's code; links with the old words, or of a code switched off, stop working.
     *
     * @param  array<string, mixed>  $changes
     *
     * @throws ReferralRefused
     */
    public function updateCode(?SuperAdmin $actor, ReferralCode $code, ?string $words, array $changes, string $reason): void
    {
        $original = $code->getAttributes();
        $fields = ['code' => true, 'is_active' => true, 'program_id' => true, 'max_uses' => true, 'expires_at' => true, 'rule_multiplier' => true];

        if ($words !== null) {
            $this->codes->rename($code, $words);
        }

        $code->update($changes);
        $this->audit->record($actor, 'referrals.code.updated', $code, array_intersect_key($original, $fields), array_intersect_key($code->getAttributes(), $fields), $reason);
    }

    /** Rule a referral out, taking back what it earned. */
    public function reject(?SuperAdmin $actor, Referral $referral, string $reason): void
    {
        $this->referrals->reject($referral, $reason);
        $this->audit->record($actor, 'referrals.rejected', $referral, reason: $reason);
    }

    /**
     * Put a rejected referral back.
     *
     * @throws AdminRefused
     */
    public function restore(?SuperAdmin $actor, Referral $referral, string $reason): void
    {
        if ($referral->status !== ReferralStatus::Rejected) {
            throw new AdminRefused('Only a rejected referral can be put back.', 409);
        }

        $this->referrals->restore($referral);
        $this->audit->record($actor, 'referrals.restored', $referral, reason: $reason);
    }

    /**
     * Give someone a reward by hand, in a workspace they belong to when one is chosen.
     *
     * @param  array{credits?: int, plan_id?: string, days?: int, amount_cents?: int}  $values
     */
    public function giveReward(?SuperAdmin $actor, string $userId, ?string $workspaceId, ReferralRewardType $type, array $values, string $reason): ReferralReward
    {
        $reward = ReferralReward::query()->create([
            ...$values,
            'user_id' => $userId,
            'workspace_id' => $workspaceId,
            'trigger' => ReferralTrigger::Manual,
            'reward' => $type,
            'status' => ReferralRewardStatus::Held,
            'grant_after' => now(),
            'reason' => $reason,
            'idempotency_key' => 'manual:'.Str::uuid7(),
        ]);
        $this->audit->record($actor, 'referrals.reward.given', $reward, null, $reward->only(['user_id', 'workspace_id', 'reward', 'credits', 'plan_id', 'days', 'amount_cents']), $reason);
        $this->rewards->grant($reward);

        return $reward->refresh();
    }

    /**
     * Approve a reward that waits and give it now, or give a held one early; false when it can't be given yet and is tried again later.
     *
     * @throws AdminRefused
     */
    public function approveReward(?SuperAdmin $actor, ReferralReward $reward, string $reason): bool
    {
        if (! in_array($reward->status, [ReferralRewardStatus::AwaitingApproval, ReferralRewardStatus::Held], true)) {
            throw new AdminRefused('This reward was already given or taken back.', 409);
        }

        $reward->update(['status' => ReferralRewardStatus::Held, 'grant_after' => now()]);
        $this->audit->record($actor, 'referrals.reward.approved', $reward, reason: $reason);

        return $this->rewards->grant($reward);
    }

    /** Take a reward back. */
    public function revokeReward(?SuperAdmin $actor, ReferralReward $reward, string $reason): void
    {
        $this->rewards->revoke($reward, $reason);
        $this->audit->record($actor, 'referrals.reward.revoked', $reward, reason: $reason);
    }

    /** Stop an email domain's sign-ups counting as referrals. */
    public function blockDomain(?SuperAdmin $actor, string $domain, ?string $reason): ReferralBlockedDomain
    {
        $blocked = ReferralBlockedDomain::query()->create(['domain' => $domain, 'reason' => $reason]);
        $this->audit->record($actor, 'referrals.domain.blocked', $blocked, null, $blocked->only(['domain', 'reason']));

        return $blocked;
    }

    /** Let a domain's sign-ups count again. */
    public function unblockDomain(?SuperAdmin $actor, ReferralBlockedDomain $blocked): void
    {
        $this->audit->record($actor, 'referrals.domain.unblocked', $blocked, $blocked->only(['domain']));
        $blocked->delete();
    }
}
