<?php

declare(strict_types=1);

namespace App\Providers;

use App\Enums\Billing\PlanLimit;
use App\Models\Workspaces\Workspace;
use App\Services\Billing\PlanLimits;
use Illuminate\Support\ServiceProvider;

/** Set up billing: plan limits and what counts against them. */
class BillingServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(PlanLimits::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->app->make(PlanLimits::class)->countUsing(
            PlanLimit::Members,
            fn (Workspace $workspace): int => $workspace->members()->count() + $workspace->invitations()->pending()->where('expires_at', '>', now())->count(),
        );
    }
}
