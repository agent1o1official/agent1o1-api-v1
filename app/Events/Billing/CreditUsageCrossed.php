<?php

declare(strict_types=1);

namespace App\Events\Billing;

use App\Models\Workspaces\Workspace;
use Illuminate\Foundation\Events\Dispatchable;

/** A workspace used a new share of its period's credits. */
final readonly class CreditUsageCrossed
{
    use Dispatchable;

    /**
     * Create a new event instance.
     */
    public function __construct(public Workspace $workspace, public int $percent) {}
}
