<?php

declare(strict_types=1);

namespace App\Providers;

use App\Services\Agents\AgentHost;
use App\Services\Agents\AgentTriggerTarget;
use App\Services\Runtime\Hosts\SessionHosts;
use App\Services\Triggers\TriggerTargets;
use Illuminate\Support\ServiceProvider;

/** Put worker agents on Runtime as a host, and on Triggers as something they start. */
final class AgentsServiceProvider extends ServiceProvider
{
    /** Register any application services. */
    public function register(): void
    {
        $this->app->afterResolving(SessionHosts::class, function (SessionHosts $hosts): void {
            $hosts->register($this->app->make(AgentHost::class));
        });

        $this->app->afterResolving(TriggerTargets::class, function (TriggerTargets $targets): void {
            $targets->register($this->app->make(AgentTriggerTarget::class));
        });
    }
}
