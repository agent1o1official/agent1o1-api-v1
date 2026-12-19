<?php

declare(strict_types=1);

namespace App\Jobs\Triggers;

use App\Contracts\Triggers\WatchedTriggerSource;
use App\Models\Triggers\ProviderWatch;
use App\Services\Triggers\Push\PushSources;
use App\Services\Triggers\Push\WatchManager;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;

/** Extend one provider watch before it expires; a failure is recorded on the watch and retried by the next renewal run. */
final class RenewProviderWatchJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public string $watchId,
    ) {
        $lane = config('queue.lanes.triggers');
        $this->onQueue(is_string($lane) ? $lane : null);
    }

    /**
     * Let one renewal per watch run at a time.
     *
     * @return list<object>
     */
    public function middleware(): array
    {
        return [new WithoutOverlapping($this->watchId)->releaseAfter(30)->expireAfter(180)];
    }

    /** Renew the watch. */
    public function handle(PushSources $sources, WatchManager $watches): void
    {
        $watch = ProviderWatch::query()->find($this->watchId);
        $source = $watch === null ? null : $sources->source($watch->provider);

        if ($watch !== null && $source instanceof WatchedTriggerSource) {
            $watches->renew($source, $watch);
        }
    }
}
