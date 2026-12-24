<?php

declare(strict_types=1);

namespace App\Exceptions\Runs;

use App\Exceptions\ApiException;

/** Thrown when a run has used the most credits its workspace's plan allows one run. */
final class RunBudgetExceeded extends ApiException
{
    public function __construct(
        public readonly int $limit,
        public readonly int $used,
    ) {
        parent::__construct("This run used {$used} credits, reaching your plan's limit of {$limit} per run, so it was stopped. Upgrade your plan for bigger runs.");
    }

    /** Get the HTTP status. */
    public function status(): int
    {
        return 402;
    }
}
