<?php

declare(strict_types=1);

namespace App\Providers;

use App\Enums\Billing\PlanLimit;
use App\Models\Workspaces\Workspace;
use App\Services\Auth\PersonalData;
use App\Services\Billing\Guardrails\CostGuard;
use App\Services\Billing\PlanLimits;
use App\Services\Billing\Referrals\ReferralPersonalData;
use Illuminate\Support\ServiceProvider;
use Stripe\StripeClient;

/** Set up billing: plan limits, what counts against them, and the Stripe client. */
class BillingServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->afterResolving(PersonalData::class, function (PersonalData $data): void {
            $data->register($this->app->make(ReferralPersonalData::class));
        });

        $this->app->singleton(PlanLimits::class);
        $this->app->singleton(CostGuard::class);

        $this->app->singleton(StripeClient::class, fn (): StripeClient => new StripeClient(array_filter(['api_key' => config()->string('payments.gateways.stripe.secret', '') ?: null, 'stripe_version' => config()->string('payments.gateways.stripe.api_version', '') ?: null])));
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
