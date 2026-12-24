<?php

declare(strict_types=1);

namespace App\Services\Billing\Abuse;

use App\Enums\Billing\ClaimDecision;
use App\Models\Auth\User;
use App\Models\Billing\FreeCreditClaim;
use App\Models\Workspaces\Workspace;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Decide whether a free workspace gets the free plan's monthly credits.
 *
 * Only the owner's first workspace does, only once their email is verified,
 * and not when the owner looks like someone who already had free credits
 * (same email, same Google or GitHub account, a disposable email, or too
 * many free accounts from one network in a day). The decision is kept per
 * workspace, so it is made once.
 */
final readonly class FreeCreditPolicy
{
    public function __construct(
        private IdentitySignals $signals,
    ) {}

    /** Get why the workspace gets no free credits, or null when it does. */
    public function reasonDenied(Workspace $workspace): ?string
    {
        $owner = $workspace->owner;

        if ($owner === null) {
            return 'This workspace has no owner.';
        }

        if (config()->boolean('billing.free_credits.one_per_owner') && $this->freeWorkspaceIdFor($owner) !== $workspace->id) {
            return 'Free credits are included with your first workspace only. Choose a plan or buy credits for this one.';
        }

        if (config()->boolean('billing.free_credits.require_verified_email') && ! $owner->hasVerifiedEmail()) {
            return 'Verify your email address to receive free credits.';
        }

        $claim = $this->claimFor($owner, $workspace);

        return $claim->decision->grantsCredits() ? null : $claim->reason;
    }

    /** Get the workspace that holds the owner's free credits: the first one they made. */
    public function freeWorkspaceIdFor(User $owner): ?string
    {
        if ($owner->free_workspace_id === null) {
            $first = Workspace::withTrashed()->where('owner_id', $owner->id)->oldest()->orderBy('id')->value('id');

            if (is_string($first)) {
                User::query()->whereKey($owner->id)->whereNull('free_workspace_id')->update(['free_workspace_id' => $first]);
                $claimed = User::query()->whereKey($owner->id)->value('free_workspace_id');
                $owner->free_workspace_id = is_string($claimed) ? $claimed : null;
            }
        }

        return $owner->free_workspace_id;
    }

    /** Get the workspace's claim, making the decision the first time. */
    private function claimFor(User $owner, Workspace $workspace): FreeCreditClaim
    {
        $existing = FreeCreditClaim::query()->where('workspace_id', $workspace->id)->first();

        if ($existing !== null) {
            return $existing;
        }

        $emailHash = $this->signals->emailHash($owner);
        $oauthHash = $this->signals->oauthHash($owner);
        $networkHash = $this->signals->networkHash($owner);
        $reason = $this->abuseReason($owner, $emailHash, $oauthHash, $networkHash);

        $decision = match (true) {
            $reason === null, config('billing.abuse.enforcement') === 'off' => ClaimDecision::Granted,
            config('billing.abuse.enforcement') === 'shadow' => ClaimDecision::ShadowDenied,
            default => ClaimDecision::Denied,
        };

        try {
            return DB::transaction(fn (): FreeCreditClaim => FreeCreditClaim::query()->create([
                'user_id' => $owner->id,
                'workspace_id' => $workspace->id,
                'email_hash' => $emailHash,
                'oauth_hash' => $oauthHash,
                'network_hash' => $networkHash,
                'decision' => $decision,
                'reason' => $reason,
            ]));
        } catch (UniqueConstraintViolationException) {
            return FreeCreditClaim::query()->where('workspace_id', $workspace->id)->firstOrFail();
        }
    }

    /** Get why the owner looks like a repeat claimer, or null. */
    private function abuseReason(User $owner, string $emailHash, ?string $oauthHash, ?string $networkHash): ?string
    {
        if (config()->boolean('billing.abuse.block_disposable_email') && $this->signals->isDisposableEmail($owner)) {
            return 'Free credits are not available for disposable email addresses.';
        }

        // A deleted account's claim has no user any more, and still counts.
        $anotherPerson = fn (Builder $query): Builder => $query->whereNull('user_id')->orWhere('user_id', '!=', $owner->id);

        $claimedBefore = FreeCreditClaim::query()
            ->where($anotherPerson)
            ->whereIn('decision', [ClaimDecision::Granted, ClaimDecision::ShadowDenied])
            ->where(fn (Builder $query): Builder => $query->where('email_hash', $emailHash)->when($oauthHash !== null, fn (Builder $query): Builder => $query->orWhere('oauth_hash', $oauthHash)))
            ->exists();

        if ($claimedBefore) {
            return 'Free credits were already used by another account of yours.';
        }

        $perNetwork = config()->integer('billing.abuse.max_free_claims_per_network_per_day');

        $networkFull = $networkHash !== null && $perNetwork > 0 && FreeCreditClaim::query()
            ->where('network_hash', $networkHash)
            ->where($anotherPerson)
            ->where('decision', ClaimDecision::Granted)
            ->where('created_at', '>=', now()->subDay())
            ->count() >= $perNetwork;

        return $networkFull ? 'Too many free accounts were created from this network today.' : null;
    }
}
