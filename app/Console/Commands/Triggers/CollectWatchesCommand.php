<?php

declare(strict_types=1);

namespace App\Console\Commands\Triggers;

use App\Contracts\Triggers\WatchedTriggerSource;
use App\Models\Triggers\ProviderWatch;
use App\Services\Triggers\Push\PushSources;
use App\Services\Triggers\Push\WatchManager;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Remove provider watches no trigger uses, after a grace period, including ones whose triggers were deleted underneath them. */
#[Signature('triggers:collect-watches')]
#[Description('Remove provider watches that no trigger uses any more')]
final class CollectWatchesCommand extends Command
{
    /** Execute the console command. */
    public function handle(PushSources $sources, WatchManager $watches): int
    {
        ProviderWatch::query()->whereNull('release_at')->whereDoesntHave('subscriptions')->where('created_at', '<', now()->subMinutes(5))->update(['release_at' => now()->addMinutes(10)]);

        $removed = 0;

        foreach (ProviderWatch::query()->whereNotNull('release_at')->where('release_at', '<=', now())->lazyById(100) as $watch) {
            if ($watch->subscriptions()->exists()) {
                $watch->forceFill(['release_at' => null])->save();

                continue;
            }

            $source = $sources->source($watch->provider);

            if ($source instanceof WatchedTriggerSource) {
                $watches->remove($source, $watch);
            } else {
                $watch->delete();
            }

            $removed++;
        }

        $this->components->info("{$removed} unused watches removed.");

        return self::SUCCESS;
    }
}
