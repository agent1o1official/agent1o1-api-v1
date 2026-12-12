<?php

declare(strict_types=1);

namespace App\Events\Approvals;

use App\Models\Approvals\Approval;
use Illuminate\Foundation\Events\Dispatchable;

/** An approval was decided, expired or withdrawn; whatever waited on it goes on or stops. */
final readonly class ApprovalResolved
{
    use Dispatchable;

    public function __construct(
        public Approval $approval,
    ) {}
}
