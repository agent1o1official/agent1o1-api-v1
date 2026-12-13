<?php

declare(strict_types=1);

namespace App\Contracts\Channels;

use App\Data\Channels\PushMessage;
use App\Exceptions\Channels\PushTokenInvalid;
use App\Models\Channels\Device;

/** A push service: Firebase Cloud Messaging or Apple's push notifications. */
interface PushDriver
{
    /** Determine whether it is set up. */
    public function isAvailable(): bool;

    /**
     * Push a message to a device.
     *
     * @throws PushTokenInvalid
     */
    public function send(Device $device, PushMessage $message): void;
}
