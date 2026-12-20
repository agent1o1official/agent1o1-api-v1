<?php

declare(strict_types=1);

namespace App\Exceptions\Workspaces;

use App\Exceptions\ApiException;

/** Thrown when a suspended workspace tries to start new work. */
final class WorkspaceSuspended extends ApiException
{
    /**
     * Create a new exception instance.
     */
    public function __construct()
    {
        parent::__construct('This workspace has been suspended.');
    }

    /** Get the HTTP status: forbidden. */
    public function status(): int
    {
        return 403;
    }
}
