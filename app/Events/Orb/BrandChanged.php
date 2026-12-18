<?php

declare(strict_types=1);

namespace App\Events\Orb;

use App\Services\Orb\Brand\OrbBrand;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/** Tell every open app Orb's name or look changed, so it updates without a reload. */
final class BrandChanged implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    /**
     * Get the public brand channel: the brand is shown before anyone signs in.
     *
     * @return list<Channel>
     */
    public function broadcastOn(): array
    {
        return [new Channel('orb.brand')];
    }

    /** Get the event's name on the channel. */
    public function broadcastAs(): string
    {
        return 'brand.changed';
    }

    /**
     * Get the brand to send.
     *
     * @return array{brand: array<string, mixed>}
     */
    public function broadcastWith(): array
    {
        return ['brand' => OrbBrand::toArray()];
    }
}
