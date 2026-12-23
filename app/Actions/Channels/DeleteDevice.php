<?php

declare(strict_types=1);

namespace App\Actions\Channels;

use App\Models\Channels\Device;

/** Remove a member's device, as when signing out on it. */
final readonly class DeleteDevice
{
    /** Remove it. */
    public function handle(Device $device): void
    {
        $device->delete();
    }
}
