<?php

declare(strict_types=1);

namespace App\Providers;

use App\Services\Integrations\Registry\NodeDiscovery;
use App\Services\Integrations\Registry\NodeRegistry;
use Illuminate\Support\ServiceProvider;

/** Share one node registry, and cache the node list on `php artisan optimize`. */
final class IntegrationsServiceProvider extends ServiceProvider
{
    /** Register any application services. */
    public function register(): void
    {
        $this->app->singleton(NodeDiscovery::class);
        $this->app->singleton(NodeRegistry::class);
    }

    /** Bootstrap any application services. */
    public function boot(): void
    {
        $this->optimizes(optimize: 'nodes:cache', clear: 'nodes:clear', key: 'nodes');
    }
}
