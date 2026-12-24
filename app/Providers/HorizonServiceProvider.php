<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\Auth\User;
use App\Services\Admin\Auth\DashboardAccess;
use Illuminate\Support\Facades\Gate;
use Laravel\Horizon\HorizonApplicationServiceProvider;

/**
 * Configure the Horizon queue dashboard.
 */
class HorizonServiceProvider extends HorizonApplicationServiceProvider
{
    /** Register the Horizon and Pulse gates. */
    protected function gate(): void
    {
        Gate::define('viewHorizon', fn (?User $user = null): bool => resolve(DashboardAccess::class)->allows(request(), $user));
        Gate::define('viewPulse', fn (?User $user = null): bool => resolve(DashboardAccess::class)->allows(request(), $user));
    }
}
