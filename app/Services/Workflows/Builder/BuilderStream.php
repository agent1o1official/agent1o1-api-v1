<?php

declare(strict_types=1);

namespace App\Services\Workflows\Builder;

use Illuminate\Contracts\Cache\Repository;
use Throwable;

/**
 * Keep a builder reply's live events for a while, numbered, so an app that joins or reconnects mid-reply can catch up.
 *
 * Kept briefly and capped: past the cap or after expiry the catch-up says it is truncated, and the app reloads the stored message.
 */
final readonly class BuilderStream
{
    /**
     * How long a reply's events stay after its last one.
     */
    public const int TTL_SECONDS = 900;

    /**
     * The most events kept per reply.
     */
    public const int MAX_EVENTS = 500;

    /**
     * Create a new service instance.
     */
    public function __construct(private Repository $cache) {}

    /**
     * Keep the next event of the reply and get its number; a cache that fails loses the replay, never the reply.
     *
     * @param  array<string, mixed>  $data
     */
    public function record(string $messageId, string $event, array $data): int
    {
        try {
            $seq = (int) $this->cache->increment($this->key($messageId, 'head'));
            $this->cache->put($this->key($messageId, 'head'), $seq, self::TTL_SECONDS);

            if ($seq <= self::MAX_EVENTS) {
                $this->cache->put($this->key($messageId, (string) $seq), ['event' => $event, 'data' => [...$data, 'seq' => $seq]], self::TTL_SECONDS);
            } else {
                $this->cache->put($this->key($messageId, 'truncated'), true, self::TTL_SECONDS);
            }

            return $seq;
        } catch (Throwable $e) {
            report($e);

            return 0;
        }
    }

    /**
     * Mark the reply finished: nothing more will be sent for it.
     */
    public function finish(string $messageId): void
    {
        try {
            $this->cache->put($this->key($messageId, 'done'), true, self::TTL_SECONDS);
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * Get the reply's events after a number, in order.
     *
     * @return array{events: list<array{seq: int, event: string, data: array<string, mixed>}>, head: int, done: bool, truncated: bool}
     */
    public function since(string $messageId, int $afterSeq): array
    {
        $stored = $this->cache->get($this->key($messageId, 'head'), 0);
        $head = is_numeric($stored) ? (int) $stored : 0;
        $truncated = (bool) $this->cache->get($this->key($messageId, 'truncated'), false);
        $last = min($head, self::MAX_EVENTS);
        $events = [];

        for ($seq = $afterSeq + 1; $seq <= $last; $seq++) {
            $stored = $this->cache->get($this->key($messageId, (string) $seq));

            if (! is_array($stored) || ! is_string($stored['event'] ?? null) || ! is_array($stored['data'] ?? null)) {
                $truncated = true;

                continue;
            }

            /** @var array<string, mixed> $data */
            $data = $stored['data'];
            $events[] = ['seq' => $seq, 'event' => $stored['event'], 'data' => $data];
        }

        return ['events' => $events, 'head' => $head, 'done' => (bool) $this->cache->get($this->key($messageId, 'done'), false), 'truncated' => $truncated];
    }

    /** Get a cache key for the reply. */
    private function key(string $messageId, string $suffix): string
    {
        return "workflow-builder-stream:{$messageId}:{$suffix}";
    }
}
