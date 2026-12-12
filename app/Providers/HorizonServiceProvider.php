<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\Auth\User;
use Illuminate\Support\Facades\Gate;
use Laravel\Horizon\HorizonApplicationServiceProvider;

/**
 * Configure the Horizon queue dashboard.
 */
class HorizonServiceProvider extends HorizonApplicationServiceProvider
{
    /**
     * Register the Horizon gate.
     *
     * Horizon is always open locally. Elsewhere only the emails in horizon.allowed_emails may view it.
     */
    protected function gate(): void
    {
        Gate::define(
            'viewHorizon',
            fn (?User $user = null): bool => in_array($user?->email, config()->array('horizon.allowed_emails'), true),
        );
    }
}
