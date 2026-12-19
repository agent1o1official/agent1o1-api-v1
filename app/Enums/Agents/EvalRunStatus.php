<?php

declare(strict_types=1);

namespace App\Enums\Agents;

/** Where an eval run stands: its cases still answering or being graded, all graded, or stopped by an error. */
enum EvalRunStatus: string
{
    case Running = 'running';
    case Completed = 'completed';
    case Failed = 'failed';
}
