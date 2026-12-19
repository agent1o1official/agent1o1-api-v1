<?php

declare(strict_types=1);

namespace App\Jobs\Triggers;

use App\Contracts\Triggers\PushTriggerSource;
use App\Contracts\Triggers\WatchedTriggerSource;
use App\Enums\Triggers\SubscriptionStatus;
use App\Enums\Triggers\TriggerType;
use App\Exceptions\Integrations\ConnectorFailed;
use App\Exceptions\Triggers\WatchRefused;
use App\Models\Triggers\Trigger;
use App\Models\Triggers\TriggerSubscription;
use App\Services\Triggers\Push\PushSources;
use App\Services\Triggers\Push\WatchManager;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\RequestException;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Throwable;

/**
 * Bring a trigger's instant delivery in line with what it now wants: make it, correct it, or remove it.
 *
 * Saving a trigger only queues this, never waiting on a provider. Safe to run
 * again at any time; one at a time per trigger.
 */
#[Backoff([10, 60])]
#[Tries(3)]
final class SyncTriggerSubscriptionJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public string $triggerId,
    ) {
        $lane = config('queue.lanes.triggers');
        $this->onQueue(is_string($lane) ? $lane : null);
    }

    /**
     * Let one sync per trigger run at a time.
     *
     * @return list<object>
     */
    public function middleware(): array
    {
        return [new WithoutOverlapping($this->triggerId)->releaseAfter(30)->expireAfter(120)];
    }

    /** Make the subscription match the trigger. */
    public function handle(PushSources $sources, WatchManager $watches): void
    {
        $trigger = Trigger::query()->find($this->triggerId);

        if ($trigger === null) {
            return;
        }

        $existing = TriggerSubscription::query()->where('trigger_id', $trigger->id)->first();
        $source = $trigger->type === TriggerType::Polling && $trigger->is_active ? $sources->forTrigger($trigger) : null;

        if (! $source instanceof PushTriggerSource) {
            if ($existing !== null) {
                $existing->delete();
                $watches->release($existing);
            }

            return;
        }

        $watch = null;

        try {
            if ($source instanceof WatchedTriggerSource) {
                $watch = $watches->acquire($source, $trigger);
            }

            $routingKey = $source->routingKeyFor($trigger, $watch);
        } catch (ConnectorFailed $e) {
            $this->record($trigger, $source, SubscriptionStatus::ReconnectNeeded, $e->getMessage());

            return;
        } catch (WatchRefused $e) {
            $this->record($trigger, $source, SubscriptionStatus::Failed, "Instant delivery is not available here. {$e->getMessage()} It checks on a timer instead.");

            return;
        } catch (RequestException $e) {
            $status = $e->response->status();
            $permanent = in_array($status, [400, 401, 403, 404, 422], true);

            $this->record($trigger, $source, match (true) {
                $status === 401 => SubscriptionStatus::ReconnectNeeded,
                $permanent => SubscriptionStatus::Failed,
                default => SubscriptionStatus::Pending,
            }, match (true) {
                $status === 401 => 'The connected account was refused. Reconnect it.',
                $permanent => "Instant delivery is not available here (the provider answered {$status}). It checks on a timer instead.",
                default => $e->getMessage(),
            });

            if ($permanent) {
                return;
            }

            throw $e;
        } catch (Throwable $e) {
            $this->record($trigger, $source, SubscriptionStatus::Pending, $e->getMessage());

            throw $e;
        }

        if ($routingKey === null) {
            $this->record($trigger, $source, SubscriptionStatus::Failed, 'The connected account is not available.');

            return;
        }

        $subscription = TriggerSubscription::query()->updateOrCreate(['trigger_id' => $trigger->id], [
            'workspace_id' => $trigger->workspace_id,
            'watch_id' => $watch?->id,
            'provider' => $source->provider(),
            'routing_key' => $routingKey,
            'status' => $watch->status ?? SubscriptionStatus::Active,
            'last_ok_at' => now(),
            'last_error' => $this->warningFor($source, $trigger),
        ]);

        if ($existing?->watch_id !== null && $existing->watch_id !== $subscription->watch_id) {
            $watches->release($existing);
        }
    }

    /** Get what is wrong with an otherwise working subscription, when the source can tell. */
    private function warningFor(PushTriggerSource $source, Trigger $trigger): ?string
    {
        try {
            return $source->accessWarning($trigger);
        } catch (Throwable) {
            return null;
        }
    }

    /** Keep the subscription with the reason it isn't receiving events. */
    private function record(Trigger $trigger, PushTriggerSource $source, SubscriptionStatus $status, string $error): void
    {
        $routingKey = TriggerSubscription::query()->where('trigger_id', $trigger->id)->value('routing_key');

        TriggerSubscription::query()->updateOrCreate(['trigger_id' => $trigger->id], [
            'workspace_id' => $trigger->workspace_id,
            'provider' => $source->provider(),
            'routing_key' => is_string($routingKey) ? $routingKey : '',
            'status' => $status,
            'last_error' => mb_substr($error, 0, 500),
        ]);
    }
}
