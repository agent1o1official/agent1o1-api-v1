<?php

declare(strict_types=1);

namespace App\Contracts\Admin;

/** One cheap probe of one part of the platform. */
interface HealthCheck
{
    public const string HEALTHY = 'healthy';

    public const string DEGRADED = 'degraded';

    public const string DOWN = 'down';

    public const string SKIPPED = 'skipped';

    /** Get the check's name. */
    public function name(): string;

    /**
     * Probe.
     *
     * @return array{status: string, message: string, details?: array<string, mixed>}
     */
    public function run(): array;
}
