<?php

declare(strict_types=1);

namespace App\Providers;

use App\Services\Auth\PersonalData;
use App\Services\Channels\ChannelDestinations;
use App\Services\Orb\OrbChannelDestination;
use App\Services\Orb\OrbHost;
use App\Services\Orb\OrbPersonalData;
use App\Services\Orb\Tasks\OrbTaskTriggerTarget;
use App\Services\Runtime\Hosts\SessionHosts;
use App\Services\Triggers\TriggerTargets;
use Illuminate\Support\ServiceProvider;

/** Put Orb on Runtime as a host, on Triggers as what scheduled tasks start, and on Channels as where linked members' messages go. */
final class OrbServiceProvider extends ServiceProvider
{
    /** Register any application services. */
    public function register(): void
    {
        $this->app->afterResolving(PersonalData::class, function (PersonalData $data): void {
            $data->register($this->app->make(OrbPersonalData::class));
        });

        $this->app->afterResolving(SessionHosts::class, function (SessionHosts $hosts): void {
            $hosts->register($this->app->make(OrbHost::class));
        });

        $this->app->afterResolving(TriggerTargets::class, function (TriggerTargets $targets): void {
            $targets->register($this->app->make(OrbTaskTriggerTarget::class));
        });

        $this->app->afterResolving(ChannelDestinations::class, function (ChannelDestinations $destinations): void {
            $destinations->register($this->app->make(OrbChannelDestination::class));
        });
    }
}
