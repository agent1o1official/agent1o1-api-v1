<?php

declare(strict_types=1);

namespace App\Console\Commands\Workflows;

use App\Enums\Runs\NodeRunStatus;
use App\Enums\Runs\RunStatus;
use App\Exceptions\Workflows\WorkflowJobLost;
use App\Models\Runs\NodeRun;
use App\Models\Runs\Run;
use App\Services\Workflows\Engine\RunGraph;
use App\Services\Workflows\Engine\StepFailureHandler;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

/**
 * Fail workflow steps left running far past the job timeout, whose worker died without its failure handler running.
 *
 * Steps that started child runs are left alone: they stay running as long as their children do.
 */
#[Signature('workflows:fail-stuck-steps')]
#[Description('Fail workflow steps whose worker was lost mid-way')]
final class FailStuckStepsCommand extends Command
{
    public const int STUCK_AFTER_MINUTES = 15;

    /** Execute the console command. */
    public function handle(StepFailureHandler $failures): int
    {
        $stuck = NodeRun::query()
            ->where('status', NodeRunStatus::Running)
            ->where('started_at', '<', now()->subMinutes(self::STUCK_AFTER_MINUTES))
            ->whereHas('run', fn (Builder $runs): Builder => $runs->where('status', RunStatus::Running)->where('runnable_type', Run::WORKFLOW_RUNNABLE))
            ->whereDoesntHave('childRuns')
            ->with('run')
            ->get();

        foreach ($stuck as $nodeRun) {
            $graph = RunGraph::of($nodeRun->run);
            $failures->handle($nodeRun->run, $nodeRun, RunGraph::node($graph, $nodeRun->key, $nodeRun->type), $graph, WorkflowJobLost::step());
        }

        $this->components->info("{$stuck->count()} stuck steps handled.");

        return self::SUCCESS;
    }
}
