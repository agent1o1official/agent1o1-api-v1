<?php

declare(strict_types=1);

namespace App\Providers;

use App\Services\Pages\PageTools;
use App\Services\Runtime\Tools\ToolRegistry;
use Illuminate\Support\ServiceProvider;

/** Plug Pages into the shared registries. */
final class PagesServiceProvider extends ServiceProvider
{
    /** Register any application services. */
    public function register(): void
    {
        $this->app->afterResolving(ToolRegistry::class, function (ToolRegistry $registry): void {
            $registry->register($this->app->make(PageTools::class));
        });
    }
}
