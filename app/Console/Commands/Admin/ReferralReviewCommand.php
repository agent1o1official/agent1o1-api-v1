<?php

declare(strict_types=1);

namespace App\Console\Commands\Admin;

use App\Console\Commands\Admin\Concerns\ManagesReferrals;
use App\Enums\Billing\ReferralStatus;
use App\Models\Billing\Referral;
use App\Models\Billing\ReferralReward;
use App\Services\Admin\Growth\ReferralAdmin;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/** List who joined through links, show one, rule one out, or put a rejected one back. */
#[Signature('referrals:referral
    {action : list, show, reject or restore}
    {referral? : The referral\'s id}
    {--status= : List only pending, verified, activated, converted or rejected ones}
    {--referrer= : List only those one person brought, by email}
    {--limit=25 : How many to list}
    {--reason= : Why, kept with a rejection and in the audit log}')]
#[Description('List, show, reject or restore referrals (audited)')]
final class ReferralReviewCommand extends Command
{
    use ManagesReferrals;

    /** Execute the console command. */
    public function handle(ReferralAdmin $admin): int
    {
        return $this->attempt(function () use ($admin): bool {
            $action = $this->named('action');

            if ($action === 'list') {
                return $this->list();
            }

            if (! in_array($action, ['show', 'reject', 'restore'], true)) {
                return $this->refuse('Unknown action. Use list, show, reject or restore.');
            }

            $referral = $this->findById(Referral::query(), $this->named('referral'), 'referral');

            return $referral instanceof Referral && $this->review($admin, $referral, $action);
        });
    }

    /** Show, reject or restore one. */
    private function review(ReferralAdmin $admin, Referral $referral, string $action): bool
    {
        if ($action === 'show') {
            return $this->show($referral);
        }

        if ($action === 'reject') {
            $reason = $this->text('reason');

            if ($reason === null) {
                return $this->refuse('Pass --reason: it is kept with the rejection.');
            }

            $admin->reject(null, $referral, $reason);
            $this->components->info('Referral rejected and its rewards taken back.');

            return true;
        }

        $admin->restore(null, $referral, $this->reason());
        $this->components->info("Referral put back as {$referral->refresh()->status->value}. Rewards taken back stay so; give them again with `referrals:reward give`.");

        return true;
    }

    /** List the newest. */
    private function list(): bool
    {
        $status = $this->text('status');

        if ($status !== null && ! ReferralStatus::tryFrom($status) instanceof ReferralStatus) {
            return $this->refuse('Unknown status. Use '.implode(', ', array_column(ReferralStatus::cases(), 'value')).'.');
        }

        $referrer = $this->text('referrer');
        $referrals = Referral::query()->with(['referrer', 'referred'])
            ->when($status !== null, fn (Builder $query): Builder => $query->where('status', $status))
            ->when($referrer !== null, fn (Builder $query): Builder => $query->whereHas('referrer', fn (Builder $users): Builder => $users->where('email', Str::lower((string) $referrer))))
            ->latest()->limit($this->limit($this->option('limit')))->get();

        $this->table(['Id', 'Referrer', 'Joined', 'Status', 'On'], $referrals->map(fn (Referral $referral): array => [
            $this->shortId($referral->id), $referral->referrer->email, $referral->referred->email,
            $referral->status->value.($referral->rejection_reason === null ? '' : " ({$referral->rejection_reason})"), $referral->created_at?->toDateString(),
        ])->all());

        return true;
    }

    /** Show one with what it earned. */
    private function show(Referral $referral): bool
    {
        $this->table(['Field', 'Value'], [
            ['Id', $referral->id],
            ['Referrer', $referral->referrer->email],
            ['Joined', $referral->referred->email],
            ['Programme', $referral->program->name],
            ['Status', $referral->status->value],
            ['Verified', $referral->verified_at?->toDateString() ?? '-'],
            ['Activated', $referral->activated_at?->toDateString() ?? '-'],
            ['Paid', $referral->converted_at?->toDateString() ?? '-'],
            ['Rejected because', $referral->rejection_reason ?? '-'],
        ]);
        $this->table(['Reward', 'Gives', 'Status'], $referral->rewards()->with('plan')->get()->map(fn (ReferralReward $reward): array => [$this->shortId($reward->id), $this->gives($reward), $reward->status->value])->all());

        return true;
    }
}
