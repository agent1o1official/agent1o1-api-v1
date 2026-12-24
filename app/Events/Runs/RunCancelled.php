<?php

declare(strict_types=1);

namespace App\Events\Runs;

use App\Models\Auth\User;
use App\Models\Runs\Run;
use Illuminate\Foundation\Events\Dispatchable;

/** A run was stopped; engines stop its work, and its pending approvals are withdrawn. */
final readonly class RunCancelled
{
    use Dispatchable;

    public function __construct(
        public Run $run,
        public ?User $cancelledBy = null,
    ) {}
}
