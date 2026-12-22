<?php

declare(strict_types=1);

namespace App\Console\Commands\Artifacts;

use App\Actions\Artifacts\PruneArtifacts;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Remove deleted artifacts for good once the retention period is over. */
#[Signature('artifacts:prune')]
#[Description('Remove the rows and files of artifacts deleted longer than the retention period')]
final class PruneArtifactsCommand extends Command
{
    /** Execute the console command. */
    public function handle(PruneArtifacts $prune): int
    {
        $days = config()->integer('artifacts.retention_days');

        if ($days < 1) {
            $this->components->info('Pruning is off: set ARTIFACTS_RETENTION_DAYS to turn it on.');

            return self::SUCCESS;
        }

        $this->components->info("Removed {$prune->handle($days)} artifact files.");

        return self::SUCCESS;
    }
}
