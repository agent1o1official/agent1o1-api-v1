<?php

declare(strict_types=1);

namespace App\Services\Channels;

use App\Contracts\Channels\ChannelDriver;
use App\Enums\Channels\ChannelKind;
use App\Exceptions\Channels\ChannelUnavailable;
use Illuminate\Support\Manager;
use InvalidArgumentException;

/** Pick the driver for a messaging service; a service with none yet is unavailable. */
final class ChannelManager extends Manager
{
    /** Get the default driver's name; there is none, every call names its service. */
    public function getDefaultDriver(): string
    {
        throw new InvalidArgumentException('Name the channel to use.');
    }

    /**
     * Get the driver for a service.
     *
     * @throws ChannelUnavailable
     */
    public function for(ChannelKind $kind): ChannelDriver
    {
        try {
            $driver = $this->driver($kind->value);
        } catch (InvalidArgumentException) {
            throw new ChannelUnavailable($kind);
        }

        return $driver instanceof ChannelDriver ? $driver : throw new ChannelUnavailable($kind);
    }

    /** Determine whether a service has a driver. */
    public function supports(ChannelKind $kind): bool
    {
        return isset($this->customCreators[$kind->value]) || method_exists($this, 'create'.ucfirst($kind->value).'Driver');
    }
}
