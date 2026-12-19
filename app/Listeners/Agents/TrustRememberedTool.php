<?php

declare(strict_types=1);

namespace App\Listeners\Agents;

use App\Actions\Agents\RememberApprovedTool;
use App\Enums\Approvals\ApprovalSource;
use App\Events\Approvals\ApprovalResolved;

/**
 * Let an agent's tool run without asking once a person approved it and asked to remember the choice.
 */
final readonly class TrustRememberedTool
{
    /**
     * Create a new listener instance.
     */
    public function __construct(private RememberApprovedTool $remember) {}

    /**
     * Handle the event.
     */
    public function handle(ApprovalResolved $event): void
    {
        if ($event->approval->source === ApprovalSource::AgentAction) {
            $this->remember->handle($event->approval);
        }
    }
}
