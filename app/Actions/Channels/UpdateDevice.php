<?php

declare(strict_types=1);

namespace App\Actions\Channels;

use App\Models\Channels\Device;

/** Change a member's device, noting it was just seen. */
final readonly class UpdateDevice
{
    /**
     * Save the changes.
     *
     * @param  array{name?: ?string, push_token?: ?string, push_enabled?: bool, app_version?: ?string}  $changes
     */
    public function handle(Device $device, array $changes): Device
    {
        $device->forceFill([...$changes, 'last_seen_at' => now()])->save();

        return $device;
    }
}
