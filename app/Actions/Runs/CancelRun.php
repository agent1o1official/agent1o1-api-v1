<?php

declare(strict_types=1);

namespace App\Actions\Runs;

use App\Exceptions\Runs\RunAlreadyFinished;
use App\Models\Auth\User;
use App\Models\Runs\Run;
use App\Services\Runs\RunCanceller;

/** Stop a run from the top: cancelling a child run stops the whole run it belongs to. */
final readonly class CancelRun
{
    public function __construct(
        private RunCanceller $canceller,
    ) {}

    /**
     * Cancel it.
     *
     * @throws RunAlreadyFinished
     */
    public function handle(Run $run, ?User $cancelledBy = null): Run
    {
        if ($run->status->isTerminal()) {
            throw new RunAlreadyFinished;
        }

        $root = $run;
        $seen = [$run->id => true];

        while (($parent = $root->parentRun) !== null && ! isset($seen[$parent->id])) {
            $seen[$parent->id] = true;
            $root = $parent;
        }

        $this->canceller->cancel($root, $cancelledBy);

        return $run->refresh();
    }
}
