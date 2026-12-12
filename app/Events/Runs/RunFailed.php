<?php

declare(strict_types=1);

namespace App\Events\Runs;

use App\Models\Runs\Run;
use Illuminate\Foundation\Events\Dispatchable;

/** A run failed. */
final readonly class RunFailed
{
    use Dispatchable;

    public function __construct(
        public Run $run,
    ) {}
}
