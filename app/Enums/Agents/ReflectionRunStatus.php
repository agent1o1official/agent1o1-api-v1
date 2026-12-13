<?php

declare(strict_types=1);

namespace App\Enums\Agents;

/** How a review went: still running, done, skipped for too few conversations, or failed. */
enum ReflectionRunStatus: string
{
    case Running = 'running';
    case Completed = 'completed';
    case Skipped = 'skipped';
    case Failed = 'failed';
}
