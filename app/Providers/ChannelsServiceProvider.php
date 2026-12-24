<?php

declare(strict_types=1);

namespace App\Providers;

use App\Services\Channels\ChannelManager;
use App\Services\Channels\Push\PushManager;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;

/** Pick channel and push drivers through their managers. */
final class ChannelsServiceProvider extends ServiceProvider
{
    /** Register any application services. */
    public function register(): void
    {
        $this->app->singleton(ChannelManager::class, fn (Application $app): ChannelManager => new ChannelManager($app));
        $this->app->singleton(PushManager::class, fn (Application $app): PushManager => new PushManager($app));
    }
}
