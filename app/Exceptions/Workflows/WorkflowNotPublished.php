<?php

declare(strict_types=1);

namespace App\Exceptions\Workflows;

use App\Exceptions\ApiException;

/** Thrown when starting a workflow that has no published version. */
final class WorkflowNotPublished extends ApiException
{
    public function __construct()
    {
        parent::__construct('The workflow must be published before it can run.');
    }

    /** Get the HTTP status. */
    public function status(): int
    {
        return 422;
    }
}
