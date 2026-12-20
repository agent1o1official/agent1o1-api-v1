<?php

declare(strict_types=1);

namespace App\Jobs\Admin;

use App\Enums\Admin\BackupStatus;
use App\Models\Admin\Backup;
use App\Services\Admin\System\Backups;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;

/** Run a backup a super admin started, away from the request that started it. */
#[Timeout(1800)]
#[Tries(1)]
final class RunBackupJob implements ShouldQueue
{
    use Queueable;

    /**
     * Create a new job instance.
     */
    public function __construct(public string $backupId)
    {
        $this->onConnection(config()->string('queue.long_running_connection'));
    }

    /** Execute the job. */
    public function handle(Backups $backups): void
    {
        $backup = Backup::query()->find($this->backupId);

        if ($backup instanceof Backup && $backup->status === BackupStatus::Pending) {
            $backups->perform($backup);
        }
    }
}
