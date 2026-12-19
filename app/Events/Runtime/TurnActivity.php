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
use Illuminate\Support\Str;

/**
 * A step of a running turn, as `runtime.<type>`: delta (a chunk of the reply), reasoning (a chunk of the model's thinking), tool-started or tool-finished.
 *
 * Strings are cut to STRING_LIMIT so the event stays under Reverb's size limit.
 */
final class TurnActivity implements ShouldBroadcastNow
{
    use Dispatchable;
    use InteractsWithSockets;

    public const int STRING_LIMIT = 2000;

    public string $turnId;

    public string $sessionId;

    /** The event's number in its turn, so an app that reconnects can ask for what it missed. */
    public int $seq = 0;

    /** @var array<string, mixed> */
    public array $payload;

    /** @var list<PrivateChannel> */
    private array $channels;

    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(Turn $turn, SessionHost $host, public string $type, array $payload)
    {
        $this->turnId = $turn->id;
        $this->sessionId = $turn->session_id;
        $this->channels = $host->channels($turn->session);
        $this->payload = array_map(fn (mixed $value): mixed => is_string($value) ? Str::limit($value, self::STRING_LIMIT) : $value, $payload);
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
        return "runtime.{$this->type}";
    }

    /**
     * Get the data to broadcast.
     *
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return PayloadSize::fit(['turn_id' => $this->turnId, 'session_id' => $this->sessionId, 'seq' => $this->seq, ...$this->payload]);
    }
}
