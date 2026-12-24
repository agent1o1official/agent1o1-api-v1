<?php

declare(strict_types=1);

namespace App\Events\Runtime;

use App\Contracts\Runtime\SessionHost;
use App\Models\Runtime\Turn;
use App\Services\Realtime\PayloadSize;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/** A turn was queued, started, paused or settled; the host's channels hear it. */
final class TurnChanged implements ShouldBroadcastNow
{
    use Dispatchable;
    use InteractsWithSockets;

    /** @var array<string, mixed> */
    public array $turn;

    /** @var list<PrivateChannel> */
    private array $channels;

    public function __construct(Turn $model, SessionHost $host)
    {
        $this->channels = $host->channels($model->session);
        $this->turn = [
            'id' => $model->id,
            'session_id' => $model->session_id,
            'status' => $model->status->value,
            'reply_message_id' => $model->reply_message_id,
            'error_code' => $model->error_code?->value,
            'error' => $model->error,
            'finished_at' => $model->finished_at?->toIso8601String(),
        ];
    }

    /**
     * Get the channels the event broadcasts on.
     *
     * @return list<PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return $this->channels;
    }

    /** Get the event's broadcast name. */
    public function broadcastAs(): string
    {
        return 'runtime.turn-changed';
    }

    /**
     * Get the data to broadcast.
     *
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return PayloadSize::fit($this->turn);
    }
}
