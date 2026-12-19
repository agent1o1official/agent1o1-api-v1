<?php

declare(strict_types=1);

namespace App\Console\Commands\Admin;

use App\Services\Admin\System\HealthChecks;
use App\Services\Admin\System\ScheduledCommands;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Run the health checks and keep the answer, and prune old scheduled-command runs; run every five minutes. */
#[Signature('super-admin:health-snapshot')]
#[Description('Record the platform health checks for the super admin system page')]
final class HealthSnapshotCommand extends Command
{
    /** Execute the console command. */
    public function handle(HealthChecks $health, ScheduledCommands $commands): int
    {
        $snapshot = $health->snapshot();
        $commands->prune();
        $this->components->info('Health: '.Cast::string($snapshot->getAttribute('status')).'.');

        return self::SUCCESS;
    }
}
