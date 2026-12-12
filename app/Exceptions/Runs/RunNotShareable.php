<?php

declare(strict_types=1);

namespace App\Exceptions\Runs;

use App\Exceptions\ApiException;

/** Thrown when sharing a step inside a run, or something that is not a workflow run or agent reply. */
final class RunNotShareable extends ApiException
{
    public function __construct()
    {
        parent::__construct('Only a workflow run or an agent reply can be shared, not a step inside one.');
    }

    /** Get the HTTP status. */
    public function status(): int
    {
        return 422;
    }
}
