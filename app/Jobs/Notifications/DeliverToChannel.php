<?php

declare(strict_types=1);

namespace App\Jobs\Notifications;

use App\Actions\Notifications\DeliverToChannel as DeliverToChannelAction;
use App\Models\Notifications\NotificationDelivery;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Tries;

/** Post a queued delivery to its channel, retrying a failure that may pass. */
#[Tries(self::MAX_ATTEMPTS)]
final class DeliverToChannel implements ShouldQueue
{
    use Queueable;

    private const int MAX_ATTEMPTS = 5;

    public function __construct(
        public readonly string $deliveryId,
    ) {
        $lane = config('queue.lanes.channels');
        $this->onQueue(is_string($lane) ? $lane : null);
    }

    /**
     * Get the seconds to wait between attempts.
     *
     * @return list<int>
     */
    public function backoff(): array
    {
        return [30, 120, 600, 1800];
    }

    /** Execute the job; a retryable failure is tried again later. */
    public function handle(DeliverToChannelAction $deliverToChannel): void
    {
        $delivery = NotificationDelivery::query()->find($this->deliveryId);

        if ($delivery !== null && $deliverToChannel->handle($delivery, $this->attempts() >= self::MAX_ATTEMPTS) && $this->attempts() < self::MAX_ATTEMPTS) {
            $this->release($this->backoff()[$this->attempts() - 1] ?? 1800);
        }
    }
}
