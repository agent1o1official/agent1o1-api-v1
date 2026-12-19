<?php

declare(strict_types=1);

namespace App\Console\Commands\Admin;

use App\Enums\Admin\BackupStatus;
use App\Exceptions\Admin\AdminRefused;
use App\Services\Admin\System\Backups;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Back the database up now; the scheduler runs it nightly while backups are enabled. */
#[Signature('super-admin:backup')]
#[Description('Back the database up to the backup disk')]
final class BackupCommand extends Command
{
    /** Execute the console command. */
    public function handle(Backups $backups): int
    {
        try {
            $backup = $backups->run();
        } catch (AdminRefused $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        if ($backup->status !== BackupStatus::Completed) {
            $this->components->error('The backup failed: '.Cast::string($backup->getAttribute('error')));

            return self::FAILURE;
        }

        $this->components->info("Backed up to {$backup->path}.");

        return self::SUCCESS;
    }
}
