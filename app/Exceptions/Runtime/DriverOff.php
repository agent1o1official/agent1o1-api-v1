<?php

declare(strict_types=1);

namespace App\Exceptions\Runtime;

use RuntimeException;

/** Thrown when something asks a driver that is switched off to act. */
final class DriverOff extends RuntimeException
{
    public function __construct(string $what)
    {
        parent::__construct("{$what} isn't available yet.");
    }
}
