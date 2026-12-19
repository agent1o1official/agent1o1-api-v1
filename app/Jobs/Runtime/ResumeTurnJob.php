<?php

declare(strict_types=1);

namespace App\Jobs\Runtime;

use App\Models\Runtime\Turn;
use App\Services\Runtime\Safety\ActionResumer;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;

/** Run a paused turn's approved calls on the long-running queue, then continue the conversation. */
#[Timeout(300)]
#[Tries(1)]
final class ResumeTurnJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $turnId)
    {
        $lane = config('queue.lanes.ai');
        $this->onQueue(is_string($lane) ? $lane : null);
        $this->onConnection(config()->string('queue.long_running_connection'));
    }

    /** Resume it. */
    public function handle(ActionResumer $resumer): void
    {
        $turn = Turn::query()->find($this->turnId);

        if ($turn instanceof Turn) {
            $resumer->resume($turn);
        }
    }
}
