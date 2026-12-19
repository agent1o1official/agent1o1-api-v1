<?php

declare(strict_types=1);

namespace App\Notifications\Agents;

use App\Enums\Notifications\NotificationType;
use App\Models\Agents\AgentReflectionRun;
use App\Notifications\AppNotification;

/** Tell those who manage agents that a review was skipped, when the agent's settings ask for it. */
final class AgentReviewSkipped extends AppNotification
{
    public function __construct(AgentReflectionRun $run)
    {
        parent::__construct(
            type: NotificationType::AgentReviewSkipped,
            title: "{$run->agent->name} skipped its review",
            body: $run->skip_reason,
            data: ['agent_id' => $run->agent_id, 'reflection_run_id' => $run->id],
            workspaceId: $run->workspace_id,
        );
    }
}
