<?php

declare(strict_types=1);

namespace App\Exceptions\Runs;

use App\Exceptions\ApiException;

/** Thrown when starting a workflow run would pass the plan's limit on runs at the same time. */
final class TooManyRunningWorkflows extends ApiException
{
    /**
     * Create a new exception instance.
     */
    public function __construct(public readonly int $max)
    {
        parent::__construct("Your plan runs up to {$max} workflows at a time. Wait for one to finish or upgrade your plan.");
    }

    /** Get the HTTP status: too many requests. */
    public function status(): int
    {
        return 429;
    }

    /**
     * Get which limit was hit.
     *
     * @return array{limit: string, max: int}
     */
    public function errors(): array
    {
        return ['limit' => 'max_concurrent_runs', 'max' => $this->max];
    }
}
