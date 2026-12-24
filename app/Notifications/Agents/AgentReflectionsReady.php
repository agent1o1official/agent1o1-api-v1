<?php

declare(strict_types=1);

namespace App\Notifications\Agents;

use App\Enums\Notifications\NotificationType;
use App\Models\Agents\AgentReflectionRun;
use App\Notifications\AppNotification;

/** Tell those who manage agents that a review left improvements to decide on. */
final class AgentReflectionsReady extends AppNotification
{
    public function __construct(AgentReflectionRun $run)
    {
        parent::__construct(
            type: NotificationType::AgentReflectionsReady,
            title: "{$run->agent->name} suggested {$run->reflections_count} ".($run->reflections_count === 1 ? 'improvement' : 'improvements'),
            body: "From {$run->conversations_count} recent conversations.",
            data: ['agent_id' => $run->agent_id, 'reflection_run_id' => $run->id],
            workspaceId: $run->workspace_id,
        );
    }
}
