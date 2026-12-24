<?php

declare(strict_types=1);

namespace App\Services\Admin\Models\Discovery;

use App\Jobs\Admin\EnrichProviderModelsJob;
use App\Jobs\Admin\SyncProviderModelsJob;
use App\Models\Admin\ProviderModelSync;
use App\Models\Admin\SuperAdmin;
use Illuminate\Support\Facades\Bus;

/**
 * Starts a discovery run: one queued sync per provider, read side by side in
 * a batch that tolerates failures, then one enrichment pass once they have
 * all finished. A provider already being read is left out.
 */
class ProviderModelDiscovery
{
    public function __construct(private readonly ProviderModelSyncer $syncer) {}

    /**
     * @param  list<string>  $providers
     *
     * @return list<ProviderModelSync> the sync rows queued, one per provider started
     */
    public function dispatch(array $providers, string $trigger, ?SuperAdmin $actor = null): array
    {
        $runs = [];

        foreach (array_values(array_unique($providers)) as $provider) {
            if (! $this->syncer->isActive($provider)) {
                $runs[] = $this->syncer->queue($provider, $trigger, $actor);
            }
        }

        if ($runs === []) {
            return [];
        }

        $jobs = array_map(fn (ProviderModelSync $run): SyncProviderModelsJob => new SyncProviderModelsJob($run->provider, $trigger, $actor?->id, $run->id), $runs);

        Bus::chain([
            Bus::batch($jobs)->allowFailures()->name('model-discovery')->onQueue($jobs[0]->queue),
            new EnrichProviderModelsJob($trigger === 'schedule' ? now()->toIso8601String() : null),
        ])->dispatch();

        return $runs;
    }
}
