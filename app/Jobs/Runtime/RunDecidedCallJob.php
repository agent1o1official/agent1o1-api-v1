<?php

declare(strict_types=1);

namespace App\Jobs\Runtime;

use App\Models\Runtime\ToolCall;
use App\Services\Runtime\Safety\ActionResumer;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;

/** Run one decided call whose turn already finished, on the long-running queue, and report it in a new turn. */
#[Timeout(300)]
#[Tries(1)]
final class RunDecidedCallJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $toolCallId)
    {
        $lane = config('queue.lanes.ai');
        $this->onQueue(is_string($lane) ? $lane : null);
        $this->onConnection(config()->string('queue.long_running_connection'));
    }

    /** Run it. */
    public function handle(ActionResumer $resumer): void
    {
        $call = ToolCall::query()->find($this->toolCallId);

        if ($call instanceof ToolCall) {
            $resumer->runDecided($call);
        }
    }
}
