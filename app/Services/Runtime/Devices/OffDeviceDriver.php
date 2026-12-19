<?php

declare(strict_types=1);

namespace App\Services\Runtime\Devices;

use App\Contracts\Runtime\DeviceDriver;

/** No computer use: turns aren't offered the member's computer. */
final class OffDeviceDriver implements DeviceDriver
{
    /** Determine whether the driver can be used: never. */
    public function isAvailable(): bool
    {
        return false;
    }
}
