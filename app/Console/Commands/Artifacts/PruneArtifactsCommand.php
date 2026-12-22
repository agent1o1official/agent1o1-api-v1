<?php

declare(strict_types=1);

namespace App\Console\Commands\Artifacts;

use App\Actions\Artifacts\PruneArtifacts;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Remove deleted artifacts for good once the retention period is over. */
#[Signature('artifacts:prune {--dry-run : Report what would be removed without changing anything}')]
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

        $dryRun = (bool) $this->option('dry-run');
        $report = $prune->handle($days, $dryRun);

        $this->components->info($dryRun ? 'Dry run: nothing was changed. A real run would:' : 'This run did the following:');
        $this->components->bulletList([
            "delete {$report->orphaned} customer files of disconnected channels, removed for good after {$days} days",
            "keep {$report->stillNamed} more that a message still names",
            "remove for good {$report->purged} deleted artifact versions",
            "remove {$report->withoutWorkspace} files of workspaces that no longer exist",
            "remove {$report->inbox} channel message files left behind",
        ]);

        return self::SUCCESS;
    }
}
