<?php

declare(strict_types=1);

namespace App\Console\Commands\Admin;

use App\Contracts\Admin\ProviderModelSource;
use App\Models\Admin\ProviderModelSync;
use App\Services\Admin\Models\Discovery\ProviderModelAlerts;
use App\Services\Admin\Models\Discovery\ProviderModelDiscovery;
use App\Services\Admin\Models\Discovery\ProviderModelRuleRunner;
use App\Services\Admin\Models\Discovery\ProviderModelSources;
use App\Services\Admin\Models\Discovery\ProviderModelSyncer;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Reads the providers' model lists into the staging area the super admin
 * imports from. Never changes the catalog. Queued by default (one job per
 * provider); `--now` reads them one after another here and prints what each
 * list held.
 */
#[Description('Reads every AI provider\'s model list into the model discovery staging area.')]
#[Signature('models:discover
        {provider? : One provider key, or all when omitted}
        {--now : Run inline instead of queueing}
        {--trigger=command : Recorded on each sync row (the scheduler passes "schedule")}')]
class ModelDiscoverCommand extends Command
{
    public function handle(ProviderModelSources $sources, ProviderModelSyncer $syncer, ProviderModelDiscovery $discovery, ProviderModelAlerts $alerts, ProviderModelRuleRunner $rules): int
    {
        $provider = $this->argument('provider');
        $trigger = in_array($this->option('trigger'), ['schedule', 'manual', 'command'], true) ? (string) $this->option('trigger') : 'command';

        if (is_string($provider)) {
            $source = $sources->for($provider);

            if (! $source instanceof ProviderModelSource) {
                $this->error("There is no model list source for [{$provider}].");

                return self::FAILURE;
            }

            $providers = [$source->provider()];
        } else {
            $providers = array_map(fn (ProviderModelSource $source): string => $source->provider(), $sources->available());
        }

        if ($providers === []) {
            $this->warn('No provider can be listed: none has a key configured.');

            return self::SUCCESS;
        }

        if (! $this->option('now')) {
            $runs = $discovery->dispatch($providers, $trigger);
            $this->info(sprintf('Queued %d provider(s): %s.', count($runs), implode(', ', array_map(fn (ProviderModelSync $run): string => $run->provider, $runs)) ?: 'none (all already running)'));

            return self::SUCCESS;
        }

        $started = now();
        $runs = array_map(fn (string $name): ProviderModelSync => $syncer->sync($name, $trigger), $providers);
        $syncer->enrich();

        if ($trigger === 'schedule') {
            $rules->runAll($started);
            $alerts->afterRun($started);
        }

        $this->table(
            ['Provider', 'Status', 'Found', 'New', 'Changed', 'Missing', 'Error'],
            array_map(fn (ProviderModelSync $run): array => [
                $run->provider, $run->status->value, $run->found_count, $run->new_count, $run->changed_count, $run->missing_count, $run->error ?? '',
            ], $runs),
        );

        return collect($runs)->contains(fn (ProviderModelSync $run): bool => $run->error !== null) ? self::FAILURE : self::SUCCESS;
    }
}
