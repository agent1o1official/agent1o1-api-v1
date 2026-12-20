<?php

declare(strict_types=1);

namespace App\Concerns;

use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * For queued state events: one that is not final is skipped when a newer one for the same thing was emitted before its job ran.
 *
 * A step that went running → completed in a few milliseconds then sends only
 * "completed", rather than flooding the screen with states it has left. A
 * final state is always sent. Without the cache the event is simply sent.
 */
trait SkipsSupersededStates
{
    /** Note this event as the newest for its thing; call once `emittedAt` is set. */
    protected function markNewest(string $key): void
    {
        try {
            Cache::put("broadcasts:latest:{$key}", $this->emittedAt, now()->addMinutes(10));
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /** Determine if a newer state was emitted before this one's job ran; checked when it is sent, not when it is queued. */
    protected function isSuperseded(): bool
    {
        if ($this->isFinal()) {
            return false;
        }

        try {
            return Cache::integer("broadcasts:latest:{$this->supersedeKey()}", 0) > $this->emittedAt;
        } catch (Throwable $exception) {
            report($exception);

            return false;
        }
    }

    /** Get the key naming the thing whose state this is. */
    abstract protected function supersedeKey(): string;

    /** Determine if the state is final, so always sent. */
    abstract protected function isFinal(): bool;
}
