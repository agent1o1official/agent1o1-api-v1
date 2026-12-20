<?php

declare(strict_types=1);

namespace App\Jobs\Admin;

use App\Services\Admin\Models\Discovery\ProviderModelAlerts;
use App\Services\Admin\Models\Discovery\ProviderModelRuleRunner;
use App\Services\Admin\Models\Discovery\ProviderModelSyncer;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Date;

/**
 * Runs once every provider of a discovery run has been read: fills the gaps
 * in each provider's rows from OpenRouter's, then (for a scheduled run)
 * applies the auto-import rules to what it found for the first time and
 * raises the new-model and missing-model alerts.
 */
class EnrichProviderModelsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 300;

    /**
     * @param  string|null  $alertSince  When a scheduled run started (ISO 8601), to apply the rules and alert on what it found; null does neither.
     */
    public function __construct(public ?string $alertSince = null)
    {
        $this->onConnection(config()->string('queue.long_running_connection'));
    }

    public function handle(ProviderModelSyncer $syncer, ProviderModelAlerts $alerts, ProviderModelRuleRunner $rules): void
    {
        $syncer->enrich();

        if ($this->alertSince !== null) {
            $rules->runAll(Date::parse($this->alertSince));
            $alerts->afterRun(Date::parse($this->alertSince));
        }
    }
}
