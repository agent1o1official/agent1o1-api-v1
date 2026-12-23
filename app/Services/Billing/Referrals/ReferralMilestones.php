<?php

declare(strict_types=1);

namespace App\Services\Billing\Referrals;

use App\Data\Billing\ReferralPayment;
use App\Enums\Billing\BillingInterval;
use App\Enums\Billing\CreditPackStatus;
use App\Enums\Billing\PlanGrantStatus;
use App\Enums\Billing\SubscriptionStatus;
use App\Models\Auth\User;
use App\Models\Billing\CreditPack;
use App\Models\Billing\CreditTransaction;
use App\Models\Billing\PlanGrant;
use App\Models\Billing\Referral;
use App\Models\Billing\Subscription;
use App\Models\Billing\TrialClaim;
use App\Models\Workspaces\Workspace;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * What a person who joined has done, read from the billing records rather than from payment webhooks, so it is the same on every gateway and nothing missed can lose a reward.
 *
 * Only workspaces they own count: joining someone else's team earns nothing. When a workspace changed hands, a payment stays with who owned it at the time.
 */
final readonly class ReferralMilestones
{
    /** Determine whether the person who joined did the work their program asks for, in time: enough charged work of the kind it counts, within its window after joining. */
    public function hasActivated(Referral $referral): bool
    {
        $program = $referral->program;
        $since = $referral->created_at;
        $sources = $program->activation_work->sources();

        return CreditTransaction::query()->whereIn('workspace_id', Workspace::query()->where('owner_id', $referral->referred_id)->select('id'))
            ->when($sources !== null, fn (Builder $query): Builder => $query->whereIn('source_type', $sources ?? []))
            ->when($since !== null, fn (Builder $query): Builder => $query->where('created_at', '>=', $since))
            ->when($since !== null && $program->activation_window_days !== null, fn (Builder $query): Builder => $query->where('created_at', '<=', $since?->addDays($program->activation_window_days ?? 0)))
            ->limit($program->activation_min_count)->count() >= $program->activation_min_count;
    }

    /** Determine whether they are paying or have bought something that wasn't refunded; a trial isn't paying. */
    public function hasPaid(User $user): bool
    {
        return $this->payments($user) !== [];
    }

    /**
     * Get what they pay for now: each running paid subscription, credit pack, and plan bought outright.
     *
     * @return list<ReferralPayment>
     */
    public function payments(User $user): array
    {
        $subscriptions = Subscription::query()->with(['plan', 'workspace.transfers'])->whereIn('workspace_id', $this->everOwned($user))->where('status', SubscriptionStatus::Active)
            ->where(fn (Builder $query): Builder => $query->whereNull('trial_ends_at')->orWhere('trial_ends_at', '<=', now()))
            ->whereHas('plan', fn (Builder $plan): Builder => $plan->where('price_monthly', '>', 0))->get()
            ->filter(fn (Subscription $subscription): bool => $this->ownedAt($user, $subscription->workspace, $subscription->current_period_starts_at ?? $subscription->created_at));
        $packs = $this->packs($user, CreditPackStatus::Active);
        $lifetimes = $this->lifetimes($user, PlanGrantStatus::Active);

        return [
            ...$subscriptions->map(fn (Subscription $subscription): ReferralPayment => $this->subscriptionPayment($subscription, 1))->values()->all(),
            ...$packs->map(fn (CreditPack $pack): ReferralPayment => new ReferralPayment('credit_pack', (int) $pack->price_cents))->values()->all(),
            ...$lifetimes->map(fn (PlanGrant $grant): ReferralPayment => new ReferralPayment('lifetime', (int) $grant->price_cents, BillingInterval::Lifetime))->values()->all(),
        ];
    }

    /** Describe a subscription's payment, the first or a later one. */
    public function subscriptionPayment(Subscription $subscription, int $number): ReferralPayment
    {
        $interval = $subscription->interval ?? BillingInterval::Monthly;

        return new ReferralPayment('subscription', $subscription->plan?->priceFor($interval) ?? 0, $interval, $number);
    }

    /** Determine whether a payment of theirs was refunded, or what they bought was and they pay for nothing else; a subscription that merely ended still counts. */
    public function wasRefunded(Referral $referral): bool
    {
        if ($referral->refunded_at !== null) {
            return true;
        }

        $user = $referral->referred;

        if ($this->hasPaid($user)) {
            return false;
        }

        if ($this->paidForASubscription($user)) {
            return false;
        }

        return $this->packs($user, CreditPackStatus::Refunded)->isNotEmpty() || $this->lifetimes($user, PlanGrantStatus::Revoked)->isNotEmpty();
    }

    /** Determine whether a subscription charged them that has ended since, or that whoever they gave the workspace to pays for now. */
    private function paidForASubscription(User $user): bool
    {
        // A subscription left during its trial never charged anything, so it can't stand in for the refunded purchase.
        return Subscription::query()->with('workspace.transfers')->whereIn('workspace_id', $this->everOwned($user))
            ->where(fn (Builder $query): Builder => $query
                ->whereIn('status', [SubscriptionStatus::PastDue, SubscriptionStatus::Canceled])
                ->orWhere(fn (Builder $query): Builder => $query->where('status', SubscriptionStatus::Active)->whereHas('plan', fn (Builder $plan): Builder => $plan->where('price_monthly', '>', 0))))
            ->where(fn (Builder $query): Builder => $query->whereNull('trial_ends_at')->orWhereColumn('current_period_starts_at', '>=', 'trial_ends_at'))
            ->get()
            ->contains(fn (Subscription $subscription): bool => $this->ownedAt($user, $subscription->workspace, $subscription->trial_ends_at ?? $subscription->created_at)
                || $this->ownedAt($user, $subscription->workspace, $subscription->current_period_starts_at ?? $subscription->created_at));
    }

    /** Determine whether two people have started trials with the same card. */
    public function shareACard(User $first, User $second): bool
    {
        return TrialClaim::query()->where('user_id', $first->id)->whereNotNull('card_fingerprint')->whereIn('card_fingerprint', TrialClaim::query()->where('user_id', $second->id)->whereNotNull('card_fingerprint')->select('card_fingerprint'))->exists();
    }

    /**
     * Get the credit packs they paid for.
     *
     * @return Collection<int, CreditPack>
     */
    private function packs(User $user, CreditPackStatus $status): Collection
    {
        return CreditPack::query()->with('workspace.transfers')->whereIn('workspace_id', $this->everOwned($user))->where('status', $status)->where('price_cents', '>', 0)->get()
            ->filter(fn (CreditPack $pack): bool => $this->ownedAt($user, $pack->workspace, $pack->purchased_at ?? $pack->created_at));
    }

    /**
     * Get the plans they bought outright.
     *
     * @return Collection<int, PlanGrant>
     */
    private function lifetimes(User $user, PlanGrantStatus $status): Collection
    {
        return PlanGrant::query()->with('workspace.transfers')->whereIn('workspace_id', $this->everOwned($user))->where('status', $status)->where('price_cents', '>', 0)->get()
            ->filter(fn (PlanGrant $grant): bool => $this->ownedAt($user, $grant->workspace, $grant->granted_at ?? $grant->created_at));
    }

    /** Determine whether a person owned a workspace at a time. */
    private function ownedAt(User $user, Workspace $workspace, ?CarbonInterface $time): bool
    {
        return $workspace->ownerIdAt($time) === $user->id;
    }

    /**
     * Get the workspaces a person owns, or owned before giving them away.
     *
     * @return Builder<Workspace>
     */
    private function everOwned(User $user): Builder
    {
        return Workspace::query()->where(fn (Builder $query): Builder => $query->where('owner_id', $user->id)
            ->orWhereHas('transfers', fn (Builder $transfer): Builder => $transfer->where('previous_owner_id', $user->id)))->select('id');
    }
}
