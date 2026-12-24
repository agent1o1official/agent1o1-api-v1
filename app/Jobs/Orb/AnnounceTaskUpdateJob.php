<?php

declare(strict_types=1);

namespace App\Jobs\Orb;

use App\Models\Orb\Task;
use App\Services\Orb\Tasks\TaskAnnouncer;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Timeout;

/** Try again to post a check-in's update that waited for a pause in the member's chat. */
#[Timeout(55)]
final class AnnounceTaskUpdateJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public string $taskId,
        public string $text,
        public bool $failed,
        public int $waits,
    ) {}

    /** Post it, or wait again. */
    public function handle(TaskAnnouncer $announcer): void
    {
        $task = Task::query()->find($this->taskId);

        if ($task instanceof Task) {
            $announcer->announce($task, $this->text, $this->failed, $this->waits);
        }
    }
}
