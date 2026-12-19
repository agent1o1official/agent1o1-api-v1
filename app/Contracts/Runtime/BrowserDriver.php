<?php

declare(strict_types=1);

namespace App\Contracts\Runtime;

/** A cloud browser turns can drive, with take-control for the member; off until a driver ships. */
interface BrowserDriver
{
    /** Determine whether the driver can be used at all. */
    public function isAvailable(): bool;
}
