<?php

declare(strict_types=1);

namespace App\Console\Commands\Workflows;

use App\Enums\Runs\NodeRunStatus;
use App\Models\Runs\NodeRun;
use App\Services\Runs\RunCanceller;
use App\Services\Workflows\Engine\Breakpoints;
use App\Services\Workflows\Engine\WorkflowRunner;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Settle Wait steps past their deadline, and cancel debug runs left stopped at a breakpoint. */
#[Signature('workflows:expire-waits')]
#[Description('Settle Wait steps past their deadline and cancel idle debug runs')]
final class ExpireWaitsCommand extends Command
{
    /** Execute the console command. */
    public function handle(WorkflowRunner $runner, Breakpoints $breakpoints, RunCanceller $canceller): int
    {
        $idle = $breakpoints->cancelIdle($canceller);
        $expired = NodeRun::query()->with('run')->where('status', NodeRunStatus::AwaitingCallback)->whereNotNull('callback_expires_at')->where('callback_expires_at', '<', now())->get();

        foreach ($expired as $nodeRun) {
            rescue(fn () => $runner->expireWait($nodeRun));
        }

        $this->components->info("{$expired->count()} waits expired and {$idle} idle debug runs cancelled.");

        return self::SUCCESS;
    }
}
