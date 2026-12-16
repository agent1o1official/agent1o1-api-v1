<?php

declare(strict_types=1);

namespace App\Services\Agents;

use App\Enums\Approvals\ApprovalSource;
use App\Models\Agents\Agent;
use App\Models\Agents\AgentConversation;
use App\Models\Approvals\Approval;
use App\Models\Runtime\Session;
use App\Models\Runtime\ToolCall;
use Illuminate\Database\Eloquent\Builder;

/**
 * Find the approvals an agent asked for, in its own chats and when it worked as a sub-agent.
 */
final readonly class AgentApprovals
{
    /**
     * Get the approvals the agent asked for.
     *
     * @return Builder<Approval>
     */
    public function for(Agent $agent): Builder
    {
        $sessions = Session::query()
            ->where('workspace_id', $agent->workspace_id)
            ->where('host', AgentHost::KEY)
            ->where(fn (Builder $query): Builder => $query->where('host_id', $agent->id)->orWhereIn('host_id', AgentConversation::query()->where('agent_id', $agent->id)->select('id')))
            ->select('id');

        return Approval::query()
            ->where('workspace_id', $agent->workspace_id)
            ->where('source', ApprovalSource::AgentAction)
            ->where('subject_type', (new ToolCall)->getMorphClass())
            ->whereIn('subject_id', ToolCall::query()->whereIn('session_id', $sessions)->select('id'));
    }
}
