<?php

declare(strict_types=1);

namespace App\Services\Runtime\Devices;

use App\Contracts\Runtime\DeviceDriver;
use Illuminate\Support\Manager;

/** Pick how turns reach a member's own computer from config; only off exists so far. */
final class DeviceManager extends Manager
{
    /** Get the configured driver's name. */
    public function getDefaultDriver(): string
    {
        return config()->string('runtime.devices.driver');
    }

    /** Get the configured driver. */
    public function current(): DeviceDriver
    {
        $driver = $this->driver();

        return $driver instanceof DeviceDriver ? $driver : new OffDeviceDriver;
    }

    /** Create the off driver. */
    protected function createOffDriver(): DeviceDriver
    {
        return new OffDeviceDriver;
    }
}
