<?php

declare(strict_types=1);

namespace App\Console\Commands\Admin;

use App\Console\Commands\Admin\Concerns\ManagesReferrals;
use App\Enums\Billing\ReferralRewardStatus;
use App\Enums\Billing\ReferralRewardType;
use App\Models\Auth\User;
use App\Models\Billing\ReferralReward;
use App\Models\Workspaces\WorkspaceMember;
use App\Services\Admin\Growth\ReferralAdmin;
use App\Services\Admin\Growth\ReferralFields;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/** List referral rewards, give one by hand, approve one that waits, or take one back. */
#[Signature('referrals:reward
    {action : list, give, approve or revoke}
    {target? : The reward\'s id, or for give the member\'s email}
    {--status= : List only awaiting_approval, held, granted or revoked ones}
    {--limit=25 : How many to list}
    {--credits= : Give this many credits}
    {--plan= : Give time on this plan, by slug, with --days}
    {--days= : How many days of the plan}
    {--invoice-cents= : Give this much off the next invoice, in cents}
    {--trial-days= : Give this many more trial days}
    {--workspace= : The workspace to give it in; else the one their rewards go to}
    {--reason= : Why, for the audit log}')]
#[Description('List, give, approve or revoke referral rewards (audited)')]
final class ReferralRewardCommand extends Command
{
    use ManagesReferrals;

    /** Execute the console command. */
    public function handle(ReferralAdmin $admin): int
    {
        return $this->attempt(function () use ($admin): bool {
            $action = $this->named('action');

            if (! in_array($action, ['list', 'give', 'approve', 'revoke'], true)) {
                return $this->refuse('Unknown action. Use list, give, approve or revoke.');
            }

            if ($action === 'list') {
                return $this->list();
            }

            if ($action === 'give') {
                return $this->give($admin);
            }

            $reward = $this->findById(ReferralReward::query(), $this->named('target'), 'reward');

            return $reward instanceof ReferralReward && ($action === 'approve' ? $this->approve($admin, $reward) : $this->revoke($admin, $reward));
        });
    }

    /** List the newest. */
    private function list(): bool
    {
        $status = $this->text('status');

        if ($status !== null && ! ReferralRewardStatus::tryFrom($status) instanceof ReferralRewardStatus) {
            return $this->refuse('Unknown status. Use '.implode(', ', array_column(ReferralRewardStatus::cases(), 'value')).'.');
        }

        $rewards = ReferralReward::query()->with(['user', 'plan'])->when($status !== null, fn (Builder $query): Builder => $query->where('status', $status))->latest()->limit($this->limit($this->option('limit')))->get();
        $this->table(['Id', 'For', 'Gives', 'Why', 'Status', 'On'], $rewards->map(fn (ReferralReward $reward): array => [
            $this->shortId($reward->id), $reward->user->email, $this->gives($reward), $reward->trigger->value, $reward->status->value,
            $reward->status === ReferralRewardStatus::Held ? 'due '.$reward->grant_after?->toDateString() : ($reward->granted_at ?? $reward->created_at)?->toDateString(),
        ])->all());

        return true;
    }

    /** Give one by hand. */
    private function give(ReferralAdmin $admin): bool
    {
        $user = User::query()->where('email', Str::lower($this->named('target') ?? ''))->first();

        if (! $user instanceof User) {
            return $this->refuse('No member has that email.');
        }

        $type = match (true) {
            $this->text('credits') !== null => ReferralRewardType::Credits,
            $this->text('plan') !== null, $this->text('days') !== null => ReferralRewardType::PlanTime,
            $this->text('invoice-cents') !== null => ReferralRewardType::InvoiceCredit,
            $this->text('trial-days') !== null => ReferralRewardType::TrialDays,
            default => null,
        };

        if ($type === null) {
            return $this->refuse('Pass one of --credits, --plan with --days, --invoice-cents or --trial-days.');
        }

        $workspaceId = $this->text('workspace');
        $fields = $this->validated([
            'user_id' => $user->id,
            'workspace_id' => $workspaceId,
            'reward_type' => $type->value,
            'credits' => $this->text('credits'),
            'plan_id' => $this->text('plan') === null ? null : $this->planId((string) $this->text('plan')),
            'duration_days' => $this->text('days'),
            'amount_cents' => $this->text('invoice-cents'),
            'trial_days' => $this->text('trial-days'),
        ], ReferralFields::reward());

        if ($workspaceId !== null && ! WorkspaceMember::query()->where('workspace_id', $workspaceId)->where('user_id', $user->id)->exists()) {
            return $this->refuse('They are not a member of that workspace.');
        }

        $reward = $admin->giveReward(null, $user->id, $workspaceId, $type, match ($type) {
            ReferralRewardType::Credits => ['credits' => Cast::int($fields['credits'])],
            ReferralRewardType::PlanTime => ['plan_id' => Cast::string($fields['plan_id']), 'days' => Cast::int($fields['duration_days'])],
            ReferralRewardType::InvoiceCredit => ['amount_cents' => Cast::int($fields['amount_cents'])],
            ReferralRewardType::TrialDays => ['days' => Cast::int($fields['trial_days'])],
        }, $this->reason());
        $this->report($reward, "Gave {$user->email} {$this->gives($reward)} (reward {$this->shortId($reward->id)}).");

        return true;
    }

    /** Approve one that waits, or give a held one early. */
    private function approve(ReferralAdmin $admin, ReferralReward $reward): bool
    {
        $admin->approveReward(null, $reward, $this->reason());
        $this->report($reward->refresh(), 'Approved and given.');

        return true;
    }

    /** Take one back. */
    private function revoke(ReferralAdmin $admin, ReferralReward $reward): bool
    {
        if ($reward->status === ReferralRewardStatus::Revoked) {
            return $this->refuse('That reward was already taken back.');
        }

        $admin->revokeReward(null, $reward, $this->reason());
        $this->components->info('Reward taken back.');

        return true;
    }

    /** Say it was given, or that it waits until it can be. */
    private function report(ReferralReward $reward, string $given): void
    {
        if ($reward->status === ReferralRewardStatus::Granted) {
            $this->components->info($given);

            return;
        }

        $this->components->warn("Kept as {$this->shortId($reward->id)}, but it can't be given yet. It is tried again every ten minutes.");
    }
}
