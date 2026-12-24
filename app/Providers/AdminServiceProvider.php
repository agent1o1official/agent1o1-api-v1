<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\Admin\SuperAdmin;
use App\Services\Admin\Auth\SuperAdminGuard;
use App\Services\Admin\Auth\SuperAdminTokens;
use App\Services\Admin\Growth\ProductTracking;
use App\Services\Admin\System\AiActivityCard;
use App\Services\Admin\System\ScheduledCommands;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Console\Events\ScheduledTaskStarting;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

/** Put the super admin panel on the framework: its token guard and its rate limits. */
final class AdminServiceProvider extends ServiceProvider
{
    /** Register any application services. */
    public function register(): void
    {
        $this->app->singleton(ScheduledCommands::class);
    }

    /** Bootstrap any application services. */
    public function boot(): void
    {
        Event::listen(fn (ScheduledTaskStarting $event) => $this->app->make(ScheduledCommands::class)->starting($event));
        Event::listen(fn (ScheduledTaskFinished $event) => $this->app->make(ScheduledCommands::class)->finished($event));
        Event::listen(fn (ScheduledTaskFailed $event) => $this->app->make(ScheduledCommands::class)->failed($event));

        Event::subscribe(ProductTracking::class);

        Livewire::component('pulse.ai-activity', AiActivityCard::class);

        Auth::extend('super-admin-token', function (Application $app, string $name, array $config): SuperAdminGuard {
            $provider = $config['provider'] ?? null;
            $guard = new SuperAdminGuard(
                fn (Request $request): ?SuperAdmin => $app->make(SuperAdminTokens::class)->authenticate($request),
                $app->make(Request::class),
                Auth::createUserProvider(is_string($provider) ? $provider : null),
            );
            $app->refresh('request', $guard, 'setRequest');

            return $guard;
        });

        RateLimiter::for('super-admin-auth', function (Request $request): array {
            $perMinute = config()->integer('super_admin_security.rate_limits.auth');
            $email = $request->input('email');
            $limits = [Limit::perMinute($perMinute)->by('super-admin-auth-ip:'.$request->ip())];

            if (is_string($email) && $email !== '') {
                $limits[] = Limit::perMinute($perMinute)->by('super-admin-auth-email:'.hash('sha256', mb_strtolower($email)));
            }

            return $limits;
        });

        RateLimiter::for('super-admin', fn (Request $request): Limit => Limit::perMinute(config()->integer('super_admin_security.rate_limits.api'))
            ->by('super-admin:'.$this->who($request)));

        RateLimiter::for('super-admin-sensitive', fn (Request $request): Limit => Limit::perMinute(config()->integer('super_admin_security.rate_limits.sensitive'))
            ->by('super-admin-sensitive:'.$this->who($request)));
    }

    /** Get who a request counts against: the signed-in super admin, or the address. */
    private function who(Request $request): string
    {
        $admin = $request->user('super-admin');

        return $admin instanceof SuperAdmin ? $admin->id : (string) $request->ip();
    }
}
