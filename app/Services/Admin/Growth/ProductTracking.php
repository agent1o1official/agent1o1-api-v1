<?php

declare(strict_types=1);

namespace App\Services\Admin\Growth;

use App\Enums\Auth\AuthEvent;
use App\Enums\Auth\OnboardingStep;
use App\Enums\Billing\SubscriptionStatus;
use App\Enums\Runs\RunStatus;
use App\Events\Auth\OnboardingMoved;
use App\Events\Runs\RunCompleted;
use App\Events\Runs\RunFailed;
use App\Models\Agents\Agent;
use App\Models\Auth\AuthEventLog;
use App\Models\Auth\User;
use App\Models\Billing\Subscription;
use App\Models\Integrations\ConnectorCredential;
use App\Models\Runs\Run;
use App\Models\Workflows\Workflow;
use App\Models\Workspaces\Workspace;
use App\Models\Workspaces\WorkspaceInvitation;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Auth\Events\Verified;
use Illuminate\Contracts\Events\Dispatcher;

/** The moments product analytics follows: signing up, making things, running them and paying. */
final readonly class ProductTracking
{
    public function __construct(private ProductAnalytics $analytics) {}

    /** Register for the events, under the names the product funnels already use. */
    public function subscribe(Dispatcher $events): void
    {
        $made = fn (string $model): string => 'eloquent.created: '.$model;

        $events->listen($made(AuthEventLog::class), $this->signedUp(...));
        $events->listen($made(Workflow::class), fn (Workflow $workflow) => $this->by($workflow->getAttributes(), 'workflow_created'));
        $events->listen($made(Agent::class), fn (Agent $agent) => $this->by($agent->getAttributes(), 'agent_created'));
        $events->listen($made(ConnectorCredential::class), fn (ConnectorCredential $account) => $this->by($account->getAttributes(), 'connector_connected', ['connector' => $account->connector->key, 'scope' => $account->scope->value]));
        $events->listen($made(WorkspaceInvitation::class), fn (WorkspaceInvitation $invitation) => $this->analytics->capture(is_string($invitation->getAttribute('invited_by')) ? $invitation->getAttribute('invited_by') : null, 'team_invite_sent', ['role' => $invitation->role->value], Cast::string($invitation->getAttribute('workspace_id'))));
        $events->listen([$made(Subscription::class), 'eloquent.updated: '.Subscription::class], $this->subscription(...));
        $events->listen(Verified::class, function (Verified $event): void {
            if ($event->user instanceof User) {
                $this->analytics->capture($event->user->id, 'email_verified');
            }
        });
        $events->listen(OnboardingMoved::class, fn (OnboardingMoved $event) => $this->analytics->capture($event->user->id, "onboarding_{$event->what}", $event->step instanceof OnboardingStep ? ['step' => $event->step->value] : [], $event->user->current_workspace_id));
        $events->listen([RunCompleted::class, RunFailed::class], fn (RunCompleted|RunFailed $event) => $this->run($event->run, $event instanceof RunCompleted));
    }

    /** Send a sign-up with how the person signed up: email, google or github. */
    private function signedUp(AuthEventLog $log): void
    {
        if ($log->event !== AuthEvent::Registered) {
            return;
        }

        $provider = $log->context['provider'] ?? null;

        $this->analytics->capture(is_string($log->user_id) ? $log->user_id : null, 'user_signed_up', ['method' => is_string($provider) ? $provider : 'email']);
    }

    /**
     * Record something a member made.
     *
     * @param  array<string, mixed>  $made
     * @param  array<string, mixed>  $properties
     */
    private function by(array $made, string $event, array $properties = []): void
    {
        $this->analytics->capture(is_string($made['created_by'] ?? null) ? $made['created_by'] : null, $event, $properties, Cast::string($made['workspace_id'] ?? ''));
    }

    /** Record a subscription starting to count, or ending. */
    private function subscription(Subscription $subscription): void
    {
        if (! $subscription->wasRecentlyCreated && ! $subscription->wasChanged('status')) {
            return;
        }

        $event = match (true) {
            $subscription->isEntitling() => 'subscription_started',
            $subscription->status === SubscriptionStatus::Canceled => 'subscription_canceled',
            default => null,
        };

        if ($event !== null) {
            $owner = Workspace::query()->whereKey($subscription->workspace_id)->value('owner_id');
            $this->analytics->capture(is_string($owner) ? $owner : null, $event, ['plan' => $subscription->plan?->slug, 'interval' => $subscription->interval?->value, 'gateway' => $subscription->gateway->value, 'trial' => $subscription->status === SubscriptionStatus::Trialing], $subscription->workspace_id);
        }
    }

    /** Record a run ending, and someone's first one that worked. */
    private function run(Run $run, bool $worked): void
    {
        if ($run->parent_run_id !== null || blank(config('services.posthog.token'))) {
            return;
        }

        $properties = ['what' => $run->runnable_type, 'trigger' => $run->trigger_type, 'duration_ms' => $run->durationMs()];
        $this->analytics->capture($run->triggered_by, $worked ? 'run_completed' : 'run_failed', $properties, $run->workspace_id);

        if ($worked && $run->triggered_by !== null && ! Run::query()->where('triggered_by', $run->triggered_by)->whereNull('parent_run_id')->where('status', RunStatus::Completed)->whereKeyNot($run->id)->exists()) {
            $this->analytics->capture($run->triggered_by, 'first_run_succeeded', [...$properties, 'seconds_since_signup' => (int) ($run->triggeredBy?->created_at?->diffInSeconds(now()) ?? 0)], $run->workspace_id);
        }
    }
}
