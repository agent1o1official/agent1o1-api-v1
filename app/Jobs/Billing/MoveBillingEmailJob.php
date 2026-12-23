<?php

declare(strict_types=1);

namespace App\Jobs\Billing;

use App\Actions\Billing\MoveBillingEmail;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;

/** Move a transferred workspace's billing emails to its new owner off the request, so Stripe being down never stops a transfer. */
#[Tries(5)]
#[Timeout(55)]
final class MoveBillingEmailJob implements ShouldQueue
{
    use Queueable;

    /** Create a new job instance. */
    public function __construct(public string $workspaceId, public string $previousOwnerId)
    {
        $this->afterCommit();
    }

    /**
     * Get the seconds to wait between attempts.
     *
     * @return list<int>
     */
    public function backoff(): array
    {
        return [60, 300, 1800, 7200];
    }

    /** Move them, when the workspace and its previous owner are still there. */
    public function handle(MoveBillingEmail $moveBillingEmail): void
    {
        $workspace = Workspace::query()->find($this->workspaceId);
        $previousOwner = User::query()->find($this->previousOwnerId);

        if ($workspace instanceof Workspace && $previousOwner instanceof User) {
            $moveBillingEmail->handle($workspace, $previousOwner);
        }
    }
}
