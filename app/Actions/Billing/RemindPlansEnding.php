<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Actions\Notifications\SendNotification;
use App\Enums\Billing\SubscriptionStatus;
use App\Models\Billing\PlanGrant;
use App\Models\Billing\Subscription;
use App\Notifications\Billing\PlanEnding;
use App\Notifications\Billing\TrialEnding;

/** Remind workspaces, once each, before a trial turns into a charge or paid time runs out. */
final readonly class RemindPlansEnding
{
    public function __construct(private SendNotification $sendNotification) {}

    /** Send the reminders due now and get how many went out. */
    public function handle(): int
    {
        return $this->trials() + $this->subscriptions() + $this->grants();
    }

    /** Remind workspaces whose trial is about to end and isn't cancelled. */
    private function trials(): int
    {
        $due = Subscription::query()->with('workspace')
            ->where('status', SubscriptionStatus::Trialing)->whereNull('ends_at')->whereNull('trial_reminded_at')
            ->whereBetween('trial_ends_at', [now(), now()->addDays(config()->integer('billing.reminders.trial_days'))])
            ->get();

        foreach ($due as $subscription) {
            $subscription->forceFill(['trial_reminded_at' => now()])->save();
            $this->sendNotification->handle($subscription->workspace->ownersAndAdmins(), new TrialEnding($subscription->workspace, $subscription->trial_ends_at ?? now()));
        }

        return $due->count();
    }

    /** Remind workspaces whose cancelled subscription is about to end. */
    private function subscriptions(): int
    {
        $due = Subscription::query()->entitling()->with(['workspace', 'plan'])
            ->whereNull('end_reminded_at')
            ->whereBetween('ends_at', [now(), now()->addDays(config()->integer('billing.reminders.ending_days'))])
            ->get();

        foreach ($due as $subscription) {
            $subscription->forceFill(['end_reminded_at' => now()])->save();
            $this->sendNotification->handle($subscription->workspace->ownersAndAdmins(), new PlanEnding($subscription->workspace, $subscription->plan->name ?? 'paid', $subscription->ends_at ?? now()));
        }

        return $due->count();
    }

    /** Remind workspaces whose granted plan time is about to end. */
    private function grants(): int
    {
        $due = PlanGrant::query()->active()->with(['workspace', 'plan'])
            ->whereNull('end_reminded_at')
            ->whereBetween('expires_at', [now(), now()->addDays(config()->integer('billing.reminders.ending_days'))])
            ->get();

        foreach ($due as $grant) {
            $grant->forceFill(['end_reminded_at' => now()])->save();
            $this->sendNotification->handle($grant->workspace->ownersAndAdmins(), new PlanEnding($grant->workspace, $grant->plan->name ?? 'paid', $grant->expires_at ?? now()));
        }

        return $due->count();
    }
}
