<?php

declare(strict_types=1);

namespace App\Providers;

use App\Services\Runtime\Browser\BrowserManager;
use App\Services\Runtime\Devices\DeviceManager;
use App\Services\Runtime\Sandbox\SandboxManager;
use App\Services\Runtime\Tools\HistoryTools;
use App\Services\Runtime\Tools\MemoryTools;
use App\Services\Runtime\Tools\NodeTools;
use App\Services\Runtime\Tools\SandboxTools;
use App\Services\Runtime\Tools\SubagentTools;
use App\Services\Runtime\Tools\ToolRegistry;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;

/** Give every runtime turn the shared tools, and pick the sandbox, browser and device drivers. */
final class RuntimeServiceProvider extends ServiceProvider
{
    /** Register any application services. */
    public function register(): void
    {
        $this->app->singleton(SandboxManager::class, fn (Application $app): SandboxManager => new SandboxManager($app));
        $this->app->singleton(BrowserManager::class, fn (Application $app): BrowserManager => new BrowserManager($app));
        $this->app->singleton(DeviceManager::class, fn (Application $app): DeviceManager => new DeviceManager($app));

        $this->app->afterResolving(ToolRegistry::class, function (ToolRegistry $registry): void {
            $registry->register($this->app->make(HistoryTools::class));
            $registry->register($this->app->make(MemoryTools::class));
            $registry->register($this->app->make(NodeTools::class));
            $registry->register($this->app->make(SubagentTools::class));
            $registry->register($this->app->make(SandboxTools::class));
        });
    }
}
