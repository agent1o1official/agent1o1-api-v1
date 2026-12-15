<?php

declare(strict_types=1);

namespace App\Notifications\Agents;

use App\Enums\Notifications\NotificationType;
use App\Models\Agents\AgentScore;
use App\Notifications\AppNotification;

/** Tell owners and admins a conversation failed a criterion they want to hear about. */
final class AgentChatNeedsAttention extends AppNotification
{
    public function __construct(AgentScore $score)
    {
        parent::__construct(
            type: NotificationType::AgentChatNeedsAttention,
            title: "A chat with {$score->agent->name} needs attention",
            body: $score->summary,
            data: ['agent_id' => $score->agent_id, 'conversation_id' => $score->conversation_id],
            workspaceId: $score->workspace_id,
        );
    }
}
