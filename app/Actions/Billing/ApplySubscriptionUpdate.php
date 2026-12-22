<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Actions\Notifications\SendNotification;
use App\Data\Billing\PaymentCard;
use App\Data\Billing\SubscriptionUpdate;
use App\Enums\Billing\PaymentGateway;
use App\Enums\Billing\SubscriptionStatus;
use App\Events\Billing\SubscriptionPaidAgain;
use App\Models\Billing\BillingCustomer;
use App\Models\Billing\Subscription;
use App\Models\Billing\TrialClaim;
use App\Models\Workspaces\Workspace;
use App\Notifications\Billing\PaymentFailed;
use App\Notifications\Billing\PaymentRecovered;
use App\Notifications\Billing\PlanPurchased;
use App\Notifications\Billing\SubscriptionCanceled;
use App\Notifications\Billing\SubscriptionRenewed;
use App\Services\Billing\Abuse\TrialCreditPolicy;
use App\Services\Billing\Credits\UsagePeriods;
use App\Services\Billing\Payments\PaymentManager;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/** Mirror a gateway's news about a subscription, check a starting trial's card, and keep the workspace's credits on its plan and cycle. */
final readonly class ApplySubscriptionUpdate
{
    public function __construct(
        private UsagePeriods $usagePeriods,
        private TrialCreditPolicy $trials,
        private PaymentManager $payments,
        private SendNotification $sendNotification,
    ) {}

    /** Save the subscription as the gateway sees it; an update for an unknown workspace is logged and skipped. */
    public function handle(SubscriptionUpdate $update): ?Subscription
    {
        $gatewayId = $update->attributes['gateway_id'];
        $existing = Subscription::query()->where('gateway', $update->gateway)->where('gateway_id', $gatewayId)->first();
        $workspace = $existing->workspace ?? $this->findWorkspace($update);

        if ($workspace === null) {
            Log::warning('Billing webhook for an unknown subscription', ['gateway' => $update->gateway->value, 'subscription' => $gatewayId]);

            return null;
        }

        $stale = false;

        $subscription = DB::transaction(function () use ($update, $workspace, $gatewayId, &$stale): Subscription {
            // A new subscription has no row to lock yet, so events arriving together wait on the workspace.
            Workspace::query()->whereKey($workspace->id)->lockForUpdate()->value('id');

            $customerId = $update->attributes['gateway_customer_id'];

            if ($customerId !== null) {
                BillingCustomer::query()->firstOrCreate(
                    ['workspace_id' => $workspace->id, 'gateway' => $update->gateway],
                    ['gateway_customer_id' => $customerId],
                );
            }

            $subscription = Subscription::query()->where('gateway', $update->gateway)->where('gateway_id', $gatewayId)->lockForUpdate()->first()
                ?? new Subscription(['workspace_id' => $workspace->id, 'gateway' => $update->gateway]);

            // Gateways deliver events out of order, and a delayed snapshot must not undo a newer one.
            if ($subscription->exists && $this->isOutdated($subscription, $update->attributes['status'], $update->attributes['current_period_starts_at'])) {
                $stale = true;

                return $subscription;
            }

            $attributes = array_filter($update->attributes, fn (mixed $value, string $key): bool => $value !== null || $key === 'ends_at', ARRAY_FILTER_USE_BOTH);

            // Razorpay never reports a cancellation scheduled for the cycle end, which we recorded when it was asked for.
            if ($attributes['ends_at'] === null && $update->gateway === PaymentGateway::Razorpay && $subscription->onGracePeriod()) {
                $attributes['ends_at'] = $subscription->ends_at;
            }

            // A new paid cycle has charged for any upgrade, so its credits are no longer held back.
            $periodStart = $attributes['current_period_starts_at'] ?? null;

            if ($subscription->exists && $attributes['status'] === SubscriptionStatus::Active && $periodStart !== null && $subscription->current_period_starts_at?->lt($periodStart) === true) {
                $subscription->forceFill(['credits_plan_id' => null]);
            }

            $subscription->forceFill($attributes)->save();

            return $subscription;
        });

        if ($stale) {
            return $subscription;
        }

        if ($subscription->status === SubscriptionStatus::Trialing && $this->trialNeedsCheck($subscription, $update->card)) {
            $this->checkTrialCard($workspace, $subscription, $update->card ?? new PaymentCard(null, null));
        }

        $this->warnOfSecondSubscription($workspace, $existing, $subscription);

        $workspace = Workspace::query()->findOrFail($workspace->id);

        $this->usagePeriods->sync($workspace);
        $this->announce($workspace, $existing, $subscription);

        return $subscription;
    }

    /** Determine whether an update is older news than what is already saved. */
    private function isOutdated(Subscription $saved, SubscriptionStatus $reported, ?CarbonImmutable $periodStart): bool
    {
        $ended = [SubscriptionStatus::Canceled, SubscriptionStatus::IncompleteExpired];

        // An ended subscription stays ended.
        if (in_array($saved->status, $ended, true)) {
            return ! in_array($reported, $ended, true);
        }

        // A billing cycle only moves forward, so a snapshot of an earlier one was delivered late; an ending still counts.
        if (! in_array($reported, $ended, true) && $periodStart instanceof CarbonImmutable && $saved->current_period_starts_at?->gt($periodStart) === true) {
            return true;
        }

        // A subscription never goes back to awaiting its first payment, unless its trial has run out.
        return $reported === SubscriptionStatus::Incomplete && $saved->status !== SubscriptionStatus::Incomplete
            && $saved->isLive() && ($saved->status !== SubscriptionStatus::Trialing || $saved->onTrial());
    }

    /**
     * Determine whether a trial still has to be recorded, or its card is only now known.
     *
     * A trial counts against the person even when no card is reported, and Razorpay's checkout confirmation starts it before the webhook brings the card.
     */
    private function trialNeedsCheck(Subscription $subscription, ?PaymentCard $card): bool
    {
        $claims = TrialClaim::query()->where('subscription_id', $subscription->id);

        if ($card instanceof PaymentCard) {
            $claims->where(fn (Builder $query): Builder => $query->whereNotNull('card_funding')->orWhereNotNull('card_fingerprint'));
        }

        return ! $claims->exists();
    }

    /** Flag a workspace now paying twice; nothing is cancelled or refunded without a person deciding. */
    private function warnOfSecondSubscription(Workspace $workspace, ?Subscription $before, Subscription $after): void
    {
        $justStarted = ! $before instanceof Subscription || ! $before->isLive() || $before->status === SubscriptionStatus::Incomplete;

        if (! $justStarted || ! $after->isLive() || $after->status === SubscriptionStatus::Incomplete) {
            return;
        }

        $others = $workspace->subscriptions()->billable()->whereKeyNot($after->id)->whereNull('ends_at')->pluck('id');

        if ($others->isNotEmpty()) {
            Log::critical('A workspace has two renewing subscriptions; cancel and refund one by hand', ['workspace_id' => $workspace->id, 'new' => $after->id, 'earlier' => $others->all()]);
        }
    }

    /** Find the workspace from the id our checkout stamped on the subscription, or from its gateway customer. */
    private function findWorkspace(SubscriptionUpdate $update): ?Workspace
    {
        $workspace = $update->workspaceId === null ? null : Workspace::query()->find($update->workspaceId);
        $customerId = $update->attributes['gateway_customer_id'];

        if ($workspace !== null || $customerId === null) {
            return $workspace;
        }

        return BillingCustomer::query()->where('gateway', $update->gateway)->where('gateway_customer_id', $customerId)->first()?->workspace;
    }

    /** Tell owners and admins when the subscription starts entitling the workspace, renews or ends, or its payment fails or recovers. */
    private function announce(Workspace $workspace, ?Subscription $before, Subscription $after): void
    {
        $unpaid = [SubscriptionStatus::PastDue, SubscriptionStatus::Unpaid];
        $wasUnpaid = $before instanceof Subscription && in_array($before->status, $unpaid, true);
        $recovered = $wasUnpaid && $after->isEntitling();
        $started = ! $recovered && $after->isEntitling() && (! $before instanceof Subscription || ! $before->isEntitling());
        $ended = $after->status === SubscriptionStatus::Canceled && $before instanceof Subscription && $before->status !== SubscriptionStatus::Canceled;

        if ($started && $after->plan !== null) {
            $this->sendNotification->handle($workspace->ownersAndAdmins(), new PlanPurchased($workspace, $after->plan->name));
        }

        if ($before instanceof Subscription && ! $wasUnpaid && in_array($after->status, $unpaid, true)) {
            $this->sendNotification->handle($workspace->ownersAndAdmins(), new PaymentFailed($workspace, max(1, $after->dunning_attempts), $after->id, $after->dunning_invoice_id, $after->dunning_next_attempt_at));
        }

        if ($recovered) {
            $this->sendNotification->handle($workspace->ownersAndAdmins(), new PaymentRecovered($workspace));
        }

        $endedAfterFailedPayments = $ended && $before->dunning_started_at !== null;

        if (($after->isEntitling() || $ended) && $after->dunning_started_at !== null) {
            $after->forceFill(['dunning_started_at' => null, 'dunning_attempts' => 0, 'dunning_invoice_id' => null, 'dunning_next_attempt_at' => null])->save();
        }

        if ($before instanceof Subscription && $this->renewed($before, $after)) {
            $this->sendNotification->handle($workspace->ownersAndAdmins(), new SubscriptionRenewed($workspace));
            event(new SubscriptionPaidAgain($after));
        }

        if ($ended) {
            $this->sendNotification->handle($workspace->ownersAndAdmins(), new SubscriptionCanceled($workspace, $endedAfterFailedPayments));
        }
    }

    /** Determine whether a paid subscription moved on to its next period, rather than changing plan. */
    private function renewed(Subscription $before, Subscription $after): bool
    {
        return $before->status === SubscriptionStatus::Active
            && $after->status === SubscriptionStatus::Active
            && $before->plan_id === $after->plan_id
            && $before->interval === $after->interval
            && $before->current_period_starts_at !== null
            && ($after->current_period_starts_at?->gt($before->current_period_starts_at) ?? false);
    }

    /** Check the card a trial started with; a refused card ends the trial now, or cancels it where the gateway can't. */
    private function checkTrialCard(Workspace $workspace, Subscription $subscription, PaymentCard $card): void
    {
        $reason = $this->trials->checkCard($workspace, $subscription, $card);

        if ($reason === null) {
            return;
        }

        $this->payments->driver($subscription->gateway)->endTrial($subscription);

        Log::info('Trial ended at start', ['workspace_id' => $workspace->id, 'gateway' => $subscription->gateway->value, 'reason' => $reason]);
    }
}
