<?php

declare(strict_types=1);

namespace App\Listeners\Agents;

use App\Events\Approvals\ApprovalRequested;
use App\Services\Agents\ChatApprovals;

/**
 * Put an agent's held action in front of the team in the chat it came from, when the account allows deciding there.
 */
final readonly class PostChatApprovalCard
{
    /**
     * Create a new listener instance.
     */
    public function __construct(private ChatApprovals $approvals) {}

    /**
     * Handle the event.
     */
    public function handle(ApprovalRequested $event): void
    {
        $this->approvals->post($event->approval);
    }
}
