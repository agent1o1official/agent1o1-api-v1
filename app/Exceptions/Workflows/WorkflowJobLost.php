<?php

declare(strict_types=1);

namespace App\Exceptions\Workflows;

use RuntimeException;

/** Thrown when a workflow job's worker stopped before the job finished. */
final class WorkflowJobLost extends RuntimeException
{
    /** Describe a step whose worker stopped mid-way. */
    public static function step(): self
    {
        return new self('The step stopped before finishing: its worker was lost or timed out.');
    }

    /** Describe a run whose moving-on was lost twice. */
    public static function run(): self
    {
        return new self('The run stopped moving: the work deciding its next steps was lost.');
    }
}
