<?php

declare(strict_types=1);

namespace App\Services\Realtime;

use Illuminate\Broadcasting\BroadcastException;
use Illuminate\Broadcasting\BroadcastManager;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Support\Facades\Cache;
use Override;

/**
 * Send live events as usual, but never let Reverb being down fail the work that raised one.
 *
 * An event sent straight away (a reply streaming, say) that Reverb refuses is
 * dropped: apps catch up from the stream log when they reconnect. The outage
 * is reported once a minute, not once per event.
 */
final class ResilientBroadcastManager extends BroadcastManager
{
    /** Send or queue the event, swallowing a refused immediate send. */
    #[Override]
    public function queue(mixed $event): void
    {
        if (! $event instanceof ShouldBroadcastNow) {
            parent::queue($event);

            return;
        }

        try {
            parent::queue($event);
        } catch (BroadcastException $exception) {
            if (Cache::add('realtime:broadcast-refused', true, 60)) {
                report($exception);
            }
        }
    }
}
