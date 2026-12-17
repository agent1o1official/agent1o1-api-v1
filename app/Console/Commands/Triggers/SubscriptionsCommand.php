<?php

declare(strict_types=1);

namespace App\Console\Commands\Triggers;

use App\Enums\Triggers\SubscriptionStatus;
use App\Jobs\Triggers\RenewProviderWatchJob;
use App\Jobs\Triggers\SyncTriggerSubscriptionJob;
use App\Models\Triggers\ProviderWatch;
use App\Models\Triggers\TriggerSubscription;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;

/** Show the instant triggers' subscriptions and provider watches by provider and status, and renew or re-check the stuck ones. */
#[Signature('triggers:subscriptions
    {--renew : Renew every watch that runs out within a day}
    {--resync : Check again every subscription that is not active}')]
#[Description('Show trigger subscriptions and provider watches by provider and status, and renew or re-check them')]
final class SubscriptionsCommand extends Command
{
    /** Execute the console command. */
    public function handle(): int
    {
        $this->line('Subscriptions');
        $this->table(['Provider', 'Status', 'Count'], TriggerSubscription::query()->get(['provider', 'status'])
            ->groupBy(fn (TriggerSubscription $subscription): string => "{$subscription->provider}|{$subscription->status->value}")
            ->map(fn (Collection $group, string $key): array => [...explode('|', $key), $group->count()])->sortKeys()->values()->all());

        $this->line('Provider watches');
        $this->table(['Provider', 'Status', 'Count', 'Run out within a day'], ProviderWatch::query()->get(['provider', 'status', 'expires_at'])
            ->groupBy(fn (ProviderWatch $watch): string => "{$watch->provider}|{$watch->status->value}")
            ->map(fn (Collection $group, string $key): array => [...explode('|', $key), $group->count(), $group->filter(fn (ProviderWatch $watch): bool => $watch->expires_at !== null && $watch->expires_at->between(now(), now()->addDay()))->count()])
            ->sortKeys()->values()->all());

        if ($this->option('renew')) {
            $count = 0;
            ProviderWatch::query()->where('expires_at', '<=', now()->addDay())->whereNull('release_at')->eachById(function (ProviderWatch $watch) use (&$count): void {
                dispatch(new RenewProviderWatchJob($watch->id));
                $count++;
            });
            $this->components->info("Queued {$count} renewals.");
        }

        if ($this->option('resync')) {
            $count = 0;
            TriggerSubscription::query()->whereNot('status', SubscriptionStatus::Active)->eachById(function (TriggerSubscription $subscription) use (&$count): void {
                dispatch(new SyncTriggerSubscriptionJob(Cast::string($subscription->trigger_id)));
                $count++;
            });
            $this->components->info("Queued {$count} re-checks.");
        }

        return self::SUCCESS;
    }
}
