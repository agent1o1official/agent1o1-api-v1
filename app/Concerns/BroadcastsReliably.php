<?php

declare(strict_types=1);

namespace App\Concerns;

/**
 * For events that reach Reverb through the queue: retried when a deploy or a Reverb restart drops them, sent only
 * once the change that caused them is committed, and on the broadcasts lane so they don't wait behind other work.
 *
 * Retries can deliver an older event after a newer one, so such an event stamps `emitted_at` for subscribers to
 * drop an event older than what they already show.
 */
trait BroadcastsReliably
{
    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [1, 5];

    public bool $afterCommit = true;

    /** Get the queue the broadcast waits on. */
    public function broadcastQueue(): ?string
    {
        $lane = config('queue.lanes.broadcasts');

        return is_string($lane) ? $lane : null;
    }
}
