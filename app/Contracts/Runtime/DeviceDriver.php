<?php

declare(strict_types=1);

namespace App\Contracts\Runtime;

/** A member's own computer turns can act on through the desktop app; off until a driver ships. */
interface DeviceDriver
{
    /** Determine whether the driver can be used at all. */
    public function isAvailable(): bool;
}
