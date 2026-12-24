<?php

declare(strict_types=1);

namespace App\Services\Billing\Referrals;

use App\Enums\Billing\ReferralStatus;
use App\Models\Auth\User;
use App\Models\Billing\FreeCreditClaim;
use App\Models\Billing\Referral;
use App\Models\Billing\ReferralBlockedDomain;
use App\Models\Billing\ReferralProgram;
use App\Models\Billing\TrialClaim;
use App\Models\Workspaces\Workspace;
use App\Models\Workspaces\WorkspaceMember;
use App\Services\Billing\Abuse\IdentitySignals;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/** Decide at sign-up whether a link counts, getting the reason when it doesn't. */
final readonly class ReferralFraud
{
    /** Mail services anyone can use, where a shared domain says nothing. */
    private const array PUBLIC_DOMAINS = ['gmail.com', 'googlemail.com', 'outlook.com', 'hotmail.com', 'live.com', 'yahoo.com', 'icloud.com', 'me.com', 'proton.me', 'protonmail.com', 'aol.com', 'gmx.com', 'zoho.com', 'rediffmail.com'];

    public function __construct(private IdentitySignals $signals) {}

    /** Get why the link doesn't count, or null when it does. */
    public function reason(ReferralProgram $program, User $referrer, User $joined): ?string
    {
        if ($referrer->id === $joined->id || $this->signals->emailHash($referrer) === $this->signals->emailHash($joined)) {
            return 'You can\'t refer yourself.';
        }

        if (Referral::query()->where('referrer_id', $joined->id)->where('referred_id', $referrer->id)->exists()) {
            return 'Two accounts can\'t refer each other.';
        }

        if ($this->hadAnAccountBefore($joined)) {
            return 'They already had an account.';
        }

        if ($program->block_disposable_email && $this->signals->isDisposableEmail($joined)) {
            return 'Sign-ups with throwaway email addresses don\'t count.';
        }

        $domain = Str::lower(Str::after($joined->email, '@'));

        if (ReferralBlockedDomain::covers($domain)) {
            return 'Sign-ups from this email domain don\'t count.';
        }

        if ($program->block_same_domain && $domain === Str::lower(Str::after($referrer->email, '@')) && ! in_array($domain, self::PUBLIC_DOMAINS, true)) {
            return 'They are from the same company.';
        }

        if ($program->block_shared_workspace && WorkspaceMember::query()->where('user_id', $joined->id)->whereIn('workspace_id', WorkspaceMember::query()->where('user_id', $referrer->id)->select('workspace_id'))->exists()) {
            return 'They already share a workspace.';
        }

        $network = $this->signals->networkHash($joined);

        if ($network !== null && Referral::query()->where('referrer_id', $referrer->id)->where('network_hash', $network)->where('created_at', '>=', now()->subHours($program->network_window_hours))->count() >= $program->network_daily_limit) {
            return 'Too many sign-ups came from the same network.';
        }

        if ($program->min_account_age_days > 0 && $referrer->created_at?->gt(now()->subDays($program->min_account_age_days)) === true) {
            return 'The account that shared the link is too new.';
        }

        if (! $this->onEligiblePlan($program, $referrer)) {
            return 'The plan of the account that shared the link can\'t earn referral rewards.';
        }

        if ($program->monthly_referral_limit !== null && Referral::query()->where('referrer_id', $referrer->id)->where('status', '!=', ReferralStatus::Rejected)->where('created_at', '>=', now()->startOfMonth())->count() >= $program->monthly_referral_limit) {
            return 'This link has reached its limit for the month.';
        }

        return null;
    }

    /** Determine whether the same inbox already had free credits or a trial under another account, deleted ones included. */
    private function hadAnAccountBefore(User $joined): bool
    {
        $emailHash = $this->signals->emailHash($joined);
        $another = fn (Builder $query): Builder => $query->whereNull('user_id')->orWhere('user_id', '!=', $joined->id);

        return FreeCreditClaim::query()->where('email_hash', $emailHash)->where($another)->exists()
            || TrialClaim::query()->where('email_hash', $emailHash)->where($another)->exists();
    }

    /** Determine whether the referrer owns a workspace on one of the plans the programme rewards; any plan does when it names none. */
    private function onEligiblePlan(ReferralProgram $program, User $referrer): bool
    {
        $plans = array_values(array_filter($program->referrer_plan_ids ?? []));

        return $plans === [] || Workspace::query()->where('owner_id', $referrer->id)->get()->contains(fn (Workspace $workspace): bool => in_array($workspace->currentPlan()?->id, $plans, true));
    }
}
