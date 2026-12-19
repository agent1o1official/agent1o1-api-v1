<?php

declare(strict_types=1);

namespace App\Events\Runs;

use App\Models\Runs\Run;
use Illuminate\Foundation\Events\Dispatchable;

/** A run finished successfully. */
final readonly class RunCompleted
{
    use Dispatchable;

    public function __construct(
        public Run $run,
    ) {}
}
