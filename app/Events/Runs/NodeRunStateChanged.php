<?php

declare(strict_types=1);

namespace App\Events\Runs;

use App\Concerns\BroadcastsReliably;
use App\Concerns\SkipsSupersededStates;
use App\Models\Runs\NodeRun;
use App\Services\Realtime\PayloadSize;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Support\Str;

/** A step started, moved on or finished; the run screen updates from it. */
final class NodeRunStateChanged implements ShouldBroadcast
{
    use BroadcastsReliably;
    use Dispatchable;
    use InteractsWithSockets;
    use SkipsSupersededStates;

    public const int ERROR_LIMIT = 1000;

    /** @var array<string, mixed> */
    public array $nodeRun;

    public string $channel;

    public string $nodeRunId;

    /** Whether the state is one it stays in. */
    public bool $final;

    /** When the change happened, in milliseconds, so a late retry can be told from a newer event. */
    public int $emittedAt;

    public function __construct(NodeRun $nodeRun)
    {
        $this->emittedAt = (int) (microtime(true) * 1000);
        $this->nodeRunId = $nodeRun->id;
        $this->channel = "workspaces.{$nodeRun->run->workspace_id}.runs.{$nodeRun->run_id}";
        $this->nodeRun = [
            'id' => $nodeRun->id,
            'run_id' => $nodeRun->run_id,
            'key' => $nodeRun->key,
            'type' => $nodeRun->type,
            'status' => $nodeRun->status->value,
            'attempt' => $nodeRun->attempt,
            'error' => $nodeRun->error === null ? null : Str::limit($nodeRun->error, self::ERROR_LIMIT),
            'started_at' => $nodeRun->started_at?->toIso8601String(),
            'finished_at' => $nodeRun->finished_at?->toIso8601String(),
        ];
        $this->final = $nodeRun->status->isTerminal();
        $this->markNewest($this->supersedeKey());
    }

    /**
     * Get the channels the event broadcasts on.
     *
     * @return list<PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return $this->isSuperseded() ? [] : [new PrivateChannel($this->channel)];
    }

    /** Get the event's broadcast name. */
    public function broadcastAs(): string
    {
        return 'node-run.state-changed';
    }

    /**
     * Get the data to broadcast.
     *
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return PayloadSize::fit([...$this->nodeRun, 'emitted_at' => $this->emittedAt]);
    }

    /** Get the key naming the step whose state this is. */
    protected function supersedeKey(): string
    {
        return "node-run:{$this->nodeRunId}";
    }

    /** Determine if the state is final, so always sent. */
    protected function isFinal(): bool
    {
        return $this->final;
    }
}
