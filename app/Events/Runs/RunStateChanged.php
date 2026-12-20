<?php

declare(strict_types=1);

namespace App\Events\Runs;

use App\Concerns\BroadcastsReliably;
use App\Concerns\SkipsSupersededStates;
use App\Models\Runs\Run;
use App\Services\Realtime\PayloadSize;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Support\Str;

/** A run started, moved on or finished; live run lists and the run screen update from it. */
final class RunStateChanged implements ShouldBroadcast
{
    use BroadcastsReliably;
    use Dispatchable;
    use InteractsWithSockets;
    use SkipsSupersededStates;

    public const int ERROR_LIMIT = 1000;

    /** @var array<string, mixed> */
    public array $run;

    public string $workspaceId;

    public string $runId;

    /** Whether the state is one it stays in. */
    public bool $final;

    /** When the change happened, in milliseconds, so a late retry can be told from a newer event. */
    public int $emittedAt;

    public function __construct(Run $run)
    {
        $this->workspaceId = $run->workspace_id;
        $this->runId = $run->id;
        $this->emittedAt = (int) (microtime(true) * 1000);
        $this->run = [
            'id' => $run->id,
            'workflow_id' => $run->workflow_id,
            'runnable_type' => $run->runnable_type,
            'runnable_id' => $run->runnable_id,
            'status' => $run->status->value,
            'error' => $run->error === null ? null : Str::limit($run->error, self::ERROR_LIMIT),
            'started_at' => $run->started_at?->toIso8601String(),
            'finished_at' => $run->finished_at?->toIso8601String(),
        ];
        $this->final = $run->status->isTerminal();
        $this->markNewest($this->supersedeKey());
    }

    /**
     * Get the channels the event broadcasts on.
     *
     * @return list<PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return $this->isSuperseded() ? [] : [new PrivateChannel("workspaces.{$this->workspaceId}.runs"), new PrivateChannel("workspaces.{$this->workspaceId}.runs.{$this->runId}")];
    }

    /** Get the event's broadcast name. */
    public function broadcastAs(): string
    {
        return 'run.state-changed';
    }

    /**
     * Get the data to broadcast.
     *
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return PayloadSize::fit([...$this->run, 'emitted_at' => $this->emittedAt]);
    }

    /** Get the key naming the run whose state this is. */
    protected function supersedeKey(): string
    {
        return "run:{$this->runId}";
    }

    /** Determine if the state is final, so always sent. */
    protected function isFinal(): bool
    {
        return $this->final;
    }
}
