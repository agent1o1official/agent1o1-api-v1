<?php

declare(strict_types=1);

namespace App\Events\Billing;

use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use Illuminate\Foundation\Events\Dispatchable;

/** A subscriber about to cancel asked for help instead. */
final readonly class CancellationHelpRequested
{
    use Dispatchable;

    public function __construct(
        public Workspace $workspace,
        public User $requestedBy,
        public ?string $comment,
        public ?string $plan,
    ) {}
}
