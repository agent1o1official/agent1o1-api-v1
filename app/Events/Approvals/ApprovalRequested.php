<?php

declare(strict_types=1);

namespace App\Events\Approvals;

use App\Models\Approvals\Approval;
use Illuminate\Foundation\Events\Dispatchable;

/** Someone was asked to decide; approvers are told. */
final readonly class ApprovalRequested
{
    use Dispatchable;

    public function __construct(
        public Approval $approval,
    ) {}
}
