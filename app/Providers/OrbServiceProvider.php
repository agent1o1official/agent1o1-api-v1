<?php

declare(strict_types=1);

namespace App\Providers;

use App\Services\Channels\ChannelDestinations;
use App\Services\Orb\OrbChannelDestination;
use App\Services\Orb\OrbHost;
use App\Services\Runtime\Hosts\SessionHosts;
use Illuminate\Support\ServiceProvider;

/** Put Orb on Runtime as a host, and on Channels as where linked members' messages go. */
final class OrbServiceProvider extends ServiceProvider
{
    /** Register any application services. */
    public function register(): void
    {
        $this->app->afterResolving(SessionHosts::class, function (SessionHosts $hosts): void {
            $hosts->register($this->app->make(OrbHost::class));
        });

        $this->app->afterResolving(ChannelDestinations::class, function (ChannelDestinations $destinations): void {
            $destinations->register($this->app->make(OrbChannelDestination::class));
        });
    }
}
