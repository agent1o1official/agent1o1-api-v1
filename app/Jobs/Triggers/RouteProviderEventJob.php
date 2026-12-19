<?php

declare(strict_types=1);

namespace App\Jobs\Triggers;

use App\Contracts\Triggers\ItemPushSource;
use App\Contracts\Triggers\PollsOnEvent;
use App\Contracts\Triggers\PushTriggerSource;
use App\Data\Triggers\IncomingEvent;
use App\Enums\Triggers\ProviderEventStatus;
use App\Enums\Triggers\SubscriptionStatus;
use App\Enums\Triggers\TriggerType;
use App\Models\Triggers\ProviderEvent;
use App\Models\Triggers\ProviderWatch;
use App\Models\Triggers\Trigger;
use App\Models\Triggers\TriggerSubscription;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Triggers\Push\PushSources;
use App\Services\Triggers\TriggerIntake;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Hand one stored provider event to every trigger subscribed to it.
 *
 * Each trigger gets it through the usual intake, so dedupe, filters, credits
 * and the breaker all apply; one trigger failing never keeps the others from it.
 */
#[Backoff([5, 30])]
#[Tries(3)]
final class RouteProviderEventJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public ProviderEvent $event,
    ) {
        $lane = config('queue.lanes.triggers');
        $this->onQueue(is_string($lane) ? $lane : null);
    }

    /** Route the event to the matching subscriptions. */
    public function handle(PushSources $sources, TriggerIntake $intake): void
    {
        $this->event->refresh();

        if ($this->event->status !== ProviderEventStatus::Received) {
            return;
        }

        $source = $sources->source($this->event->provider);

        if (! $source instanceof PushTriggerSource || $this->event->routing_key === null) {
            $this->finish(ProviderEventStatus::Dropped);

            return;
        }

        if ($this->event->event_type === 'lifecycle') {
            foreach (ProviderWatch::query()->where('provider', $this->event->provider)->where('external_id', $this->event->routing_key)->pluck('id') as $watchId) {
                dispatch(new RenewProviderWatchJob(Cast::string($watchId)));
            }

            $this->finish(ProviderEventStatus::Routed);

            return;
        }

        $routed = 0;

        $subscriptions = TriggerSubscription::query()
            ->where('provider', $this->event->provider)
            ->where('routing_key', $this->event->routing_key)
            ->whereIn('status', array_filter(SubscriptionStatus::cases(), fn (SubscriptionStatus $status): bool => $status->receivesEvents()))
            ->with('trigger.workspace');

        foreach ($subscriptions->lazyById(100) as $subscription) {
            $trigger = $subscription->trigger;

            if (! $trigger->is_active || $trigger->workspace->isSuspended()) {
                continue;
            }

            try {
                $delivered = match (true) {
                    $source instanceof PollsOnEvent && $source->wantsPoll($trigger, $this->event->payload) => $this->pokePoll($trigger),
                    $source instanceof ItemPushSource => $this->deliverItem($source, $intake, $trigger),
                    default => $this->pokePoll($trigger),
                };
            } catch (Throwable $e) {
                report($e);

                continue;
            }

            if (! $delivered) {
                continue;
            }

            $subscription->forceFill([
                'status' => SubscriptionStatus::Active,
                'last_event_at' => now(),
                'last_ok_at' => now(),
                'last_error' => $subscription->status === SubscriptionStatus::Degraded ? null : $subscription->last_error,
            ])->save();
            $routed++;
        }

        $this->finish($routed > 0 ? ProviderEventStatus::Routed : ProviderEventStatus::Dropped);
    }

    /** Mark the event failed once its retries are spent. */
    public function failed(?Throwable $exception): void
    {
        $this->event->forceFill(['status' => ProviderEventStatus::Failed, 'error' => $exception instanceof Throwable ? mb_substr($exception->getMessage(), 0, 500) : null, 'processed_at' => now()])->save();
    }

    /** Hand the item the event carries to the trigger, if it wants it. */
    private function deliverItem(ItemPushSource $source, TriggerIntake $intake, Trigger $trigger): bool
    {
        $item = $source->itemFor($this->event->payload);
        $itemId = $source->itemId($item);

        if ($itemId === '' || ! $source->accepts($trigger, $item)) {
            return false;
        }

        $intake->receive($trigger, new IncomingEvent(TriggerType::Webhook, $item, $itemId));

        return true;
    }

    /** Make the trigger look now, flagging that push asked, so a running poll notices. */
    private function pokePoll(Trigger $trigger): bool
    {
        Cache::put(PollTriggerJob::pokeKey($trigger), true, now()->addMinutes(10));
        dispatch(new PollTriggerJob($trigger));

        return true;
    }

    /** Record what became of the event. */
    private function finish(ProviderEventStatus $status): void
    {
        $this->event->forceFill(['status' => $status, 'processed_at' => now()])->save();
    }
}
