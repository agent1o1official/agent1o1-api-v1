<?php

declare(strict_types=1);

namespace App\Enums\Agents;

/** Where one case of a run stands: the agent still answering or being graded, passed, failed, or the answer never came. */
enum EvalResultStatus: string
{
    case Running = 'running';
    case Passed = 'passed';
    case Failed = 'failed';
    case Errored = 'errored';

    /** Determine whether it is graded. */
    public function isSettled(): bool
    {
        return $this !== self::Running;
    }
}
