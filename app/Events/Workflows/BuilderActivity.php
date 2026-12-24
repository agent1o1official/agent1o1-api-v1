<?php

declare(strict_types=1);

namespace App\Events\Workflows;

use App\Models\Workflows\WorkflowBuilderSession;
use App\Services\Realtime\PayloadSize;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Support\Str;

/**
 * One step of a builder reply, pushed live to the session's channel as `builder.<type>`.
 *
 * Types: status, delta (a chunk of text), tool-call, tool-result, and draft
 * (the draft changed: refetch it). Every string is cut to STRING_LIMIT so the
 * event stays under Reverb's size limit; the saved message is the source of truth.
 */
final class BuilderActivity implements ShouldBroadcastNow
{
    use Dispatchable;
    use InteractsWithSockets;

    public const int STRING_LIMIT = 2000;

    public string $workspaceId;

    public string $sessionId;

    /** The event's number in its reply's stream, so an app that reconnects can ask for what it missed. */
    public int $seq = 0;

    /** @var array<string, mixed> */
    public array $payload;

    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(WorkflowBuilderSession $session, public string $messageId, public string $type, array $payload = [])
    {
        $this->workspaceId = $session->workspace_id;
        $this->sessionId = $session->id;
        $this->payload = array_map(function (mixed $value): mixed {
            if (is_array($value)) {
                $encoded = json_encode($value, JSON_INVALID_UTF8_SUBSTITUTE);

                return $encoded !== false && strlen($encoded) > self::STRING_LIMIT ? Str::limit($encoded, self::STRING_LIMIT) : $value;
            }

            return is_string($value) ? Str::limit($value, self::STRING_LIMIT) : $value;
        }, $payload);
    }

    /**
     * Get the channels the event broadcasts on.
     *
     * @return list<PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [new PrivateChannel("workspaces.{$this->workspaceId}.workflow-builder-sessions.{$this->sessionId}")];
    }

    /** Get the event's broadcast name. */
    public function broadcastAs(): string
    {
        return "builder.{$this->type}";
    }

    /**
     * Get the data to broadcast.
     *
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return PayloadSize::fit(['session_id' => $this->sessionId, 'message_id' => $this->messageId, 'seq' => $this->seq, ...$this->payload]);
    }
}
