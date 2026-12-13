<?php

declare(strict_types=1);

namespace App\Listeners\Runtime;

use App\Events\Approvals\ApprovalResolved;
use App\Jobs\Runtime\ResumeTurnJob;
use App\Models\Runtime\Turn;
use App\Services\Runtime\Safety\ActionResumer;

/** Record a decision on the tool call it held, and resume the turn once it waits on nothing. */
final readonly class ResolveToolCallApproval
{
    public function __construct(private ActionResumer $resumer) {}

    /** Handle the event. */
    public function handle(ApprovalResolved $event): void
    {
        $turn = $this->resumer->decide($event->approval);

        if ($turn instanceof Turn) {
            dispatch(new ResumeTurnJob($turn->id));
        }
    }
}
