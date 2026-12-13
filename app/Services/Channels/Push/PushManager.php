<?php

declare(strict_types=1);

namespace App\Services\Channels\Push;

use App\Contracts\Channels\PushDriver;
use App\Enums\Channels\DevicePlatform;
use Illuminate\Support\Manager;

/** Pick the push service for a device: APNs for iPhones when it is set up, Firebase for the rest. */
final class PushManager extends Manager
{
    /** Get the default driver's name. */
    public function getDefaultDriver(): string
    {
        return 'fcm';
    }

    /** Get the driver for a platform, or null when none is set up for it. */
    public function for(DevicePlatform $platform): ?PushDriver
    {
        $names = match ($platform) {
            DevicePlatform::Ios => ['apns', 'fcm'],
            DevicePlatform::Android, DevicePlatform::Web => ['fcm'],
            DevicePlatform::Desktop => [],
        };

        foreach ($names as $name) {
            $driver = $this->driver($name);

            if ($driver instanceof PushDriver && $driver->isAvailable()) {
                return $driver;
            }
        }

        return null;
    }

    /** Create the Firebase driver. */
    protected function createFcmDriver(): PushDriver
    {
        return new FcmPushDriver;
    }

    /** Create the Apple driver. */
    protected function createApnsDriver(): PushDriver
    {
        return new ApnsPushDriver;
    }
}
