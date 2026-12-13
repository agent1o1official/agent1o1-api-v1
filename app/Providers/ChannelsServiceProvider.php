<?php

declare(strict_types=1);

namespace App\Providers;

use App\Services\Channels\ChannelManager;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;

/** Pick channel drivers through one manager. */
final class ChannelsServiceProvider extends ServiceProvider
{
    /** Register any application services. */
    public function register(): void
    {
        $this->app->singleton(ChannelManager::class, fn (Application $app): ChannelManager => new ChannelManager($app));
    }
}
