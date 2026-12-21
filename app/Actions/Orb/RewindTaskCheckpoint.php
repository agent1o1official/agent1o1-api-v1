<?php

declare(strict_types=1);

namespace App\Actions\Orb;

use App\Enums\Runs\RunStatus;
use App\Models\Orb\Task;
use App\Models\Runs\Run;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Orb\Tasks\TaskSchedules;
use Illuminate\Support\Facades\DB;

/** Move a task's last-run and per-app checkpoints back when its run didn't finish, so the next run reads what this one was meant to. */
final readonly class RewindTaskCheckpoint
{
    /** Rewind it, unless a newer run has moved the checkpoint on since. */
    public function handle(Run $run): void
    {
        if ($run->runnable_type !== TaskSchedules::TARGET || $run->started_at === null) {
            return;
        }

        DB::transaction(function () use ($run): void {
            $task = Task::query()->whereKey($run->runnable_id)->lockForUpdate()->first();

            if (! $task instanceof Task || $task->last_run_at?->equalTo($run->started_at) !== true) {
                return;
            }

            $before = Run::query()->where('runnable_type', TaskSchedules::TARGET)->where('runnable_id', $task->id)->where('status', RunStatus::Completed)->latest('started_at')->first()?->started_at;
            $previous = $before?->utc();
            $failedAt = $run->started_at->utc()->toDateTimeString();
            $options = $task->options ?? [];
            $cursors = Cast::array($options['cursors'] ?? []);

            foreach ($cursors as $source => $at) {
                if ($at === $failedAt) {
                    $previous === null ? $cursors = array_diff_key($cursors, [$source => true]) : $cursors[$source] = $previous->toDateTimeString();
                }
            }

            if ($cursors !== [] || array_key_exists('cursors', $options)) {
                $options['cursors'] = $cursors;
            }

            $task->forceFill(['last_run_at' => $previous, 'options' => $options === [] ? null : $options])->save();
        });
    }
}
