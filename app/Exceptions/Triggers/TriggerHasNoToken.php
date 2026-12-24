<?php

declare(strict_types=1);

namespace App\Exceptions\Triggers;

use App\Exceptions\ApiException;

/** Thrown when rotating the token of a trigger that isn't called by a webhook. */
final class TriggerHasNoToken extends ApiException
{
    public function __construct()
    {
        parent::__construct('Only webhook triggers have a token to rotate.');
    }

    /** Get the HTTP status. */
    public function status(): int
    {
        return 422;
    }
}
