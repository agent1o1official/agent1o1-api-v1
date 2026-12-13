<?php

declare(strict_types=1);

namespace App\Services\Admin\System\Checks;

use App\Contracts\Admin\HealthCheck;

/** Check production settings that must never be left on. */
final readonly class EnvironmentCheck implements HealthCheck
{
    /** Get the check's name. */
    public function name(): string
    {
        return 'environment';
    }

    /**
     * Probe.
     *
     * @return array{status: string, message: string, details?: array<string, mixed>}
     */
    public function run(): array
    {
        $problems = [];

        if (config()->string('app.key') === '') {
            $problems[] = 'APP_KEY is empty.';
        }

        if (app()->isProduction() && config()->boolean('app.debug')) {
            $problems[] = 'Debug mode is on in production.';
        }

        if (app()->isProduction() && ! str_starts_with(config()->string('app.url'), 'https://')) {
            $problems[] = 'APP_URL does not use https.';
        }

        return $problems === [] ? ['status' => self::HEALTHY, 'message' => 'Environment settings look right.', 'details' => ['environment' => app()->environment()]] : ['status' => self::DOWN, 'message' => implode(' ', $problems)];
    }
}
