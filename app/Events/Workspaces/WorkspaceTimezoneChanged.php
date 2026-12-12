<?php

declare(strict_types=1);

namespace App\Events\Workspaces;

use App\Models\Workspaces\Workspace;
use Illuminate\Foundation\Events\Dispatchable;

/** A workspace moved to another timezone; schedules read in it move with it. */
final readonly class WorkspaceTimezoneChanged
{
    use Dispatchable;

    public function __construct(
        public Workspace $workspace,
    ) {}
}
