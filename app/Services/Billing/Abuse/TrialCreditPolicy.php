<?php

declare(strict_types=1);

namespace App\Services\Billing\Abuse;

use App\Data\Billing\PaymentCard;
use App\Enums\Billing\ClaimDecision;
use App\Models\Auth\User;
use App\Models\Billing\Subscription;
use App\Models\Billing\TrialClaim;
use App\Models\Workspaces\Workspace;
use Illuminate\Database\Eloquent\Builder;

/**
 * Decide who gets a free trial: one per workspace, per person and per card, and never on a prepaid card.
 *
 * The person is checked at checkout; the card once the gateway reports it.
 */
final readonly class TrialCreditPolicy
{
    public function __construct(
        private IdentitySignals $signals,
    ) {}

    /** Get why a checkout gets no trial, or null when it does. */
    public function trialDeniedReason(Workspace $workspace, ?User $buyer): ?string
    {
        if ($this->enforcement() === 'off') {
            return null;
        }

        $reason = $this->priorTrialReason($workspace, $buyer);

        if ($reason !== null && $this->enforcement() === 'shadow') {
            $this->record($workspace, $buyer ?? $workspace->owner, null, null, ClaimDecision::ShadowDenied, $reason);

            return null;
        }

        return $reason;
    }

    /** Check the card a trial started with, record the trial, and get why it should end now, or null. */
    public function checkCard(Workspace $workspace, Subscription $subscription, PaymentCard $card): ?string
    {
        $reason = match (true) {
            config()->boolean('billing.trials.block_prepaid_cards') && $card->funding === 'prepaid' => 'Trials are not available with prepaid cards.',
            $card->fingerprint !== null && config()->boolean('billing.trials.one_per_card') && TrialClaim::query()
                ->where('card_fingerprint', $card->fingerprint)
                ->where(fn (Builder $query): Builder => $query->whereNull('workspace_id')->orWhere('workspace_id', '!=', $workspace->id))
                ->whereIn('decision', [ClaimDecision::Granted, ClaimDecision::ShadowDenied])
                ->exists() => 'This card was already used for a trial.',
            // Several checkouts opened before any trial started all pass the checkout check, so the person is checked again here.
            default => $this->usedTrialReason($workspace, [$workspace->owner]),
        };

        $decision = match (true) {
            $reason === null, $this->enforcement() === 'off' => ClaimDecision::Granted,
            $this->enforcement() === 'shadow' => ClaimDecision::ShadowDenied,
            default => ClaimDecision::Denied,
        };

        $this->record($workspace, $workspace->owner, $subscription, $card, $decision, $reason);

        return $decision === ClaimDecision::Denied ? $reason : null;
    }

    /** Get why the workspace or the person already had their trial, or null. */
    private function priorTrialReason(Workspace $workspace, ?User $buyer): ?string
    {
        $hadTrial = Subscription::query()->where('workspace_id', $workspace->id)->whereNotNull('trial_ends_at')->exists()
            || TrialClaim::query()->where('workspace_id', $workspace->id)->where('decision', ClaimDecision::Granted)->exists();

        if ($hadTrial) {
            return 'This workspace already had a trial.';
        }

        return $this->usedTrialReason($workspace, [$buyer, $workspace->owner]);
    }

    /**
     * Get why one of these people already had their trial on another workspace, or null.
     *
     * @param  list<?User>  $people
     */
    private function usedTrialReason(Workspace $workspace, array $people): ?string
    {
        if (! config()->boolean('billing.trials.one_per_user')) {
            return null;
        }

        foreach (array_filter($people) as $person) {
            $emailHash = $this->signals->emailHash($person);
            $oauthHash = $this->signals->oauthHash($person);

            $earlier = TrialClaim::query()
                ->whereIn('decision', [ClaimDecision::Granted, ClaimDecision::ShadowDenied])
                ->where(fn (Builder $query): Builder => $query->whereNull('workspace_id')->orWhere('workspace_id', '!=', $workspace->id))
                ->where(fn (Builder $query): Builder => $query->where('user_id', $person->id)->orWhere('email_hash', $emailHash)
                    ->when($oauthHash !== null, fn (Builder $query): Builder => $query->orWhere('oauth_hash', $oauthHash)))
                ->exists();

            if ($earlier) {
                return 'You have already used a free trial.';
            }
        }

        return null;
    }

    /** Record the trial decision, keyed by subscription when there is one. */
    private function record(Workspace $workspace, ?User $person, ?Subscription $subscription, ?PaymentCard $card, ClaimDecision $decision, ?string $reason): void
    {
        $attributes = [
            'user_id' => $person?->id,
            'workspace_id' => $workspace->id,
            'email_hash' => $person instanceof User ? $this->signals->emailHash($person) : null,
            'oauth_hash' => $person instanceof User ? $this->signals->oauthHash($person) : null,
            'card_fingerprint' => $card?->fingerprint,
            'card_funding' => $card?->funding,
            'decision' => $decision,
            'reason' => $reason,
        ];

        $subscription instanceof Subscription
            ? TrialClaim::query()->updateOrCreate(['subscription_id' => $subscription->id], $attributes)
            : TrialClaim::query()->create($attributes);
    }

    /** Get how the checks are applied: enforce, shadow or off. */
    private function enforcement(): string
    {
        return config()->string('billing.abuse.enforcement', 'enforce');
    }
}
