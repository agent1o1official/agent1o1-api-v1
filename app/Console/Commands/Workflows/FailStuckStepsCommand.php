<?php

declare(strict_types=1);

namespace App\Console\Commands\Workflows;

use App\Services\Workflows\Engine\StalledRuns;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Move on workflow runs whose jobs were lost: fail steps whose worker died, and queue again what was never done. */
#[Signature('workflows:fail-stuck-steps')]
#[Description('Fail workflow steps whose worker was lost, and move on runs whose queued work was')]
final class FailStuckStepsCommand extends Command
{
    /** Execute the console command. */
    public function handle(StalledRuns $stalled): int
    {
        $this->components->info("{$stalled->recover()} stuck steps and runs handled.");

        return self::SUCCESS;
    }
}
