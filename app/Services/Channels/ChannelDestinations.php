<?php

declare(strict_types=1);

namespace App\Services\Channels;

use App\Contracts\Channels\ChannelDestination;
use Illuminate\Container\Attributes\Singleton;

/** Know where channel messages can be routed. */
#[Singleton]
final class ChannelDestinations
{
    /** @var array<string, ChannelDestination> */
    private array $destinations = [];

    /** Register a destination. */
    public function register(ChannelDestination $destination): void
    {
        $this->destinations[$destination->key()] = $destination;
    }

    /** Find a destination by key. */
    public function find(?string $key): ?ChannelDestination
    {
        return $key === null ? null : $this->destinations[$key] ?? null;
    }

    /**
     * Get the keys that can be chosen.
     *
     * @return list<string>
     */
    public function keys(): array
    {
        return array_keys($this->destinations);
    }
}
