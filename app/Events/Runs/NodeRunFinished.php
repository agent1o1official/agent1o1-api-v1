<?php

declare(strict_types=1);

namespace App\Events\Runs;

use App\Models\Runs\NodeRun;
use Illuminate\Foundation\Events\Dispatchable;

/** A step finished for the first time; it is charged now. */
final readonly class NodeRunFinished
{
    use Dispatchable;

    public function __construct(
        public NodeRun $nodeRun,
    ) {}
}
