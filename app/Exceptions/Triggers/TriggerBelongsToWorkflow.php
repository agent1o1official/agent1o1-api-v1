<?php

declare(strict_types=1);

namespace App\Exceptions\Triggers;

use App\Exceptions\ApiException;

/** Thrown when deleting a trigger a workflow's node owns, since the next publish would bring it back. */
final class TriggerBelongsToWorkflow extends ApiException
{
    public function __construct()
    {
        parent::__construct('This trigger is part of the workflow. Remove its node from the canvas, then publish.');
    }

    /** Get the HTTP status. */
    public function status(): int
    {
        return 422;
    }
}
