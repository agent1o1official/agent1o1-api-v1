<?php

declare(strict_types=1);

namespace App\Exceptions\Runs;

use App\Exceptions\ApiException;

/** Thrown when stopping a run that has already finished. */
final class RunAlreadyFinished extends ApiException
{
    public function __construct()
    {
        parent::__construct('This run has already finished.');
    }

    /** Get the HTTP status. */
    public function status(): int
    {
        return 409;
    }
}
