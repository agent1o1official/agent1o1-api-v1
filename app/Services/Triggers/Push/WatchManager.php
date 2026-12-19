<?php

declare(strict_types=1);

namespace App\Services\Triggers\Push;

use App\Contracts\Triggers\RefreshesWatchForTrigger;
use App\Contracts\Triggers\WatchedTriggerSource;
use App\Enums\Triggers\SubscriptionStatus;
use App\Exceptions\Integrations\ConnectorFailed;
use App\Exceptions\Triggers\WatchRefused;
use App\Models\Triggers\ProviderWatch;
use App\Models\Triggers\Trigger;
use App\Models\Triggers\TriggerSubscription;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Own the life of provider watches: make one for the first trigger that needs it, share it, renew it, and remove it once unused.
 *
 * The grace period before removal stops a republish, which removes and adds
 * a trigger's subscription, from recreating the provider's watch each time.
 */
final readonly class WatchManager
{
    private const int GRACE_MINUTES = 10;

    /**
     * Get the watch the trigger needs, making it if needed.
     *
     * @throws ConnectorFailed when the account can't be used
     * @throws WatchRefused when the provider refuses it in words
     * @throws RequestException when the provider answers with an error
     */
    public function acquire(WatchedTriggerSource $source, Trigger $trigger): ProviderWatch
    {
        $key = $source->watchKeyFor($trigger) ?? throw new ConnectorFailed('There is nothing to watch for this trigger.');

        /** @var ProviderWatch */
        return Cache::lock($this->lockName($source->provider(), $trigger->credential_id, $key), 60)->block(30, function () use ($source, $trigger, $key): ProviderWatch {
            $watch = ProviderWatch::query()->firstOrNew(['provider' => $source->provider(), 'credential_id' => $trigger->credential_id, 'resource_key' => $key]);
            $watch->workspace_id = $trigger->workspace_id;
            $watch->release_at = null;

            if (! $watch->exists || $watch->external_id === null || in_array($watch->status, [SubscriptionStatus::Failed, SubscriptionStatus::ReconnectNeeded], true)) {
                $source->createWatch($watch, $trigger);
                $watch->forceFill(['status' => SubscriptionStatus::Active, 'last_ok_at' => now(), 'last_error' => null]);
            } elseif ($source instanceof RefreshesWatchForTrigger && $source->watchIsStale($watch, $trigger)) {
                $source->renewWatch($watch);
                $watch->last_ok_at = now();
            }

            $watch->save();

            return $watch;
        });
    }

    /** Start the grace period for the watch behind a subscription going away, if nothing else uses it. */
    public function release(TriggerSubscription $subscription): void
    {
        $watch = $subscription->watch;

        if ($watch !== null && ! $watch->subscriptions()->whereKeyNot($subscription->id)->exists()) {
            $watch->forceFill(['release_at' => now()->addMinutes(self::GRACE_MINUTES)])->save();
        }
    }

    /** Extend the watch and pass the outcome to its subscriptions; a failure only drops it to polling once it has actually expired. */
    public function renew(WatchedTriggerSource $source, ProviderWatch $watch): void
    {
        Cache::lock($this->lockName($watch->provider, $watch->credential_id, $watch->resource_key), 60)->block(30, function () use ($source, $watch): void {
            $watch->refresh();

            try {
                $source->renewWatch($watch);
                $watch->forceFill(['status' => SubscriptionStatus::Active, 'last_ok_at' => now(), 'last_error' => null])->save();
            } catch (ConnectorFailed $e) {
                $watch->forceFill(['status' => SubscriptionStatus::ReconnectNeeded, 'last_error' => mb_substr($e->getMessage(), 0, 500)])->save();
            } catch (Throwable $e) {
                Log::warning('Provider watch renewal failed.', ['watch_id' => $watch->id, 'provider' => $watch->provider, 'error' => $e->getMessage()]);
                $expired = $watch->expires_at !== null && $watch->expires_at->isPast();
                $watch->forceFill(['status' => $expired ? SubscriptionStatus::Degraded : $watch->status, 'last_error' => mb_substr($e->getMessage(), 0, 500)])->save();
            }

            $this->propagate($source, $watch);
        });
    }

    /** Remove the provider's registration, best effort, and the row. */
    public function remove(WatchedTriggerSource $source, ProviderWatch $watch): void
    {
        try {
            $source->deleteWatch($watch);
        } catch (Throwable $e) {
            Log::info('Provider watch could not be removed at the provider.', ['watch_id' => $watch->id, 'error' => $e->getMessage()]);
        }

        $watch->delete();
    }

    /** Copy the watch's state and routing key, which a renewal can change, to its subscriptions. */
    public function propagate(WatchedTriggerSource $source, ProviderWatch $watch): void
    {
        foreach ($watch->subscriptions()->with('trigger')->get() as $subscription) {
            $subscription->forceFill([
                'status' => $watch->status,
                'routing_key' => $source->routingKeyFor($subscription->trigger, $watch) ?? $subscription->routing_key,
                'last_error' => $watch->last_error,
                'last_ok_at' => $watch->status === SubscriptionStatus::Active ? now() : $subscription->last_ok_at,
            ])->save();
        }
    }

    /** Get the lock that keeps one change to a watch at a time. */
    private function lockName(string $provider, ?string $credentialId, string $key): string
    {
        return "provider-watch:{$provider}:{$credentialId}:".hash('sha256', $key);
    }
}
