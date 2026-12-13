<?php

declare(strict_types=1);

namespace App\Providers;

use App\Services\Runtime\Tools\HistoryTools;
use App\Services\Runtime\Tools\MemoryTools;
use App\Services\Runtime\Tools\NodeTools;
use App\Services\Runtime\Tools\SubagentTools;
use App\Services\Runtime\Tools\ToolRegistry;
use Illuminate\Support\ServiceProvider;

/** Give every runtime turn the shared tools. */
final class RuntimeServiceProvider extends ServiceProvider
{
    /** Register any application services. */
    public function register(): void
    {
        $this->app->afterResolving(ToolRegistry::class, function (ToolRegistry $registry): void {
            $registry->register($this->app->make(HistoryTools::class));
            $registry->register($this->app->make(MemoryTools::class));
            $registry->register($this->app->make(NodeTools::class));
            $registry->register($this->app->make(SubagentTools::class));
        });
    }
}
