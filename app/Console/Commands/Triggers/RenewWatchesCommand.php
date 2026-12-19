<?php

declare(strict_types=1);

namespace App\Console\Commands\Triggers;

use App\Enums\Triggers\SubscriptionStatus;
use App\Jobs\Triggers\RenewProviderWatchJob;
use App\Models\Triggers\ProviderWatch;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Queue a renewal for every provider watch due to be extended. */
#[Signature('triggers:renew-watches')]
#[Description('Queue a renewal for every provider watch that is due to be extended')]
final class RenewWatchesCommand extends Command
{
    /** Execute the console command. */
    public function handle(): int
    {
        $ids = ProviderWatch::query()
            ->whereIn('status', [SubscriptionStatus::Active, SubscriptionStatus::Degraded])
            ->whereNotNull('renew_at')
            ->where('renew_at', '<=', now())
            ->whereNull('release_at')
            ->pluck('id');

        foreach ($ids as $id) {
            dispatch(new RenewProviderWatchJob(Cast::string($id)));
        }

        $this->components->info("{$ids->count()} watch renewals queued.");

        return self::SUCCESS;
    }
}
