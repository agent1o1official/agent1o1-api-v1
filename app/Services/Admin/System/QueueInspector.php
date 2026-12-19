<?php

declare(strict_types=1);

namespace App\Services\Admin\System;

use App\Services\Integrations\Nodes\Cast;
use Illuminate\Support\Facades\Queue;
use Throwable;

/** How many jobs wait on each queue, on both the normal and the long-running connection, and how long the oldest has waited. */
final readonly class QueueInspector
{
    /**
     * List the queues.
     *
     * @return list<array{name: string, connection: string, size: int, oldest_wait_seconds: ?int}>
     */
    public function queues(): array
    {
        $connections = array_values(array_unique([config()->string('queue.default'), config()->string('queue.long_running_connection', config()->string('queue.default'))]));
        $queues = [];

        foreach ($connections as $connection) {
            foreach (Cast::strings(config()->array('super_admin_health.queues.names')) as $name) {
                try {
                    $queue = Queue::connection($connection);
                    $size = $queue->size($name);
                    $oldest = $queue->creationTimeOfOldestPendingJob($name);
                } catch (Throwable) {
                    continue;
                }

                $queues[] = ['name' => $name, 'connection' => $connection, 'size' => $size, 'oldest_wait_seconds' => is_numeric($oldest) ? max(0, now()->getTimestamp() - (int) $oldest) : null];
            }
        }

        return $queues;
    }
}
