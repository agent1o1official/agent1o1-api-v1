<?php

declare(strict_types=1);

namespace App\Exceptions\Runtime;

use RuntimeException;

/** Thrown when a session names a host nothing registered. */
final class UnknownSessionHost extends RuntimeException
{
    public function __construct(string $host)
    {
        parent::__construct("No runtime host is registered as [{$host}].");
    }
}
