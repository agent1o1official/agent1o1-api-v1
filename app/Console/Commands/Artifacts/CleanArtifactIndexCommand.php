<?php

declare(strict_types=1);

namespace App\Console\Commands\Artifacts;

use App\Actions\Artifacts\RemoveDeletedFileText;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Remove the indexed text that artifacts deleted earlier left behind; run once, safe to run again. */
#[Signature('artifacts:clean-index')]
#[Description('Remove indexed text left behind by deleted artifacts')]
final class CleanArtifactIndexCommand extends Command
{
    /** Execute the console command. */
    public function handle(RemoveDeletedFileText $remove): int
    {
        $this->components->info("Removed {$remove->handle()} chunks of deleted files.");

        return self::SUCCESS;
    }
}
