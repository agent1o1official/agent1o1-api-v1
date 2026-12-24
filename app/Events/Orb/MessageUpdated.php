<?php

declare(strict_types=1);

namespace App\Events\Orb;

use App\Models\Orb\Message;
use App\Services\Realtime\PayloadSize;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Support\Str;

/** A message in a member's Orb thread changed, such as a decision card being decided; their apps update it live on `orb.{user}`. */
final class MessageUpdated implements ShouldBroadcastNow
{
    use Dispatchable;
    use InteractsWithSockets;

    public const int CONTENT_LIMIT = 4000;

    public string $userId;

    /** @var array<string, mixed> */
    public array $message;

    public function __construct(Message $model)
    {
        $this->userId = $model->thread->user_id;
        $this->message = [
            'id' => $model->id,
            'thread_id' => $model->thread_id,
            'role' => $model->role->value,
            'kind' => $model->kind->value,
            'content' => Str::limit($model->content, self::CONTENT_LIMIT),
            'card' => $model->card,
            'failed' => $model->failed,
            'runtime_turn_id' => $model->runtime_turn_id,
            'created_at' => $model->created_at?->toIso8601String(),
        ];
    }

    /**
     * Get the channels the event broadcasts on.
     *
     * @return list<PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [new PrivateChannel("orb.{$this->userId}")];
    }

    /** Get the event's broadcast name. */
    public function broadcastAs(): string
    {
        return 'orb.message.updated';
    }

    /**
     * Get the data to broadcast.
     *
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return PayloadSize::fit($this->message);
    }
}
