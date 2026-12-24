<?php

declare(strict_types=1);

namespace App\Exceptions\Runtime;

use App\Exceptions\ApiException;

/** Thrown when stopping a turn that already settled. */
final class TurnNotCancellable extends ApiException
{
    public function __construct()
    {
        parent::__construct('This turn has already finished.');
    }

    /** Get the HTTP status. */
    public function status(): int
    {
        return 409;
    }
}
