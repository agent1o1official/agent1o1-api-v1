<?php

declare(strict_types=1);

namespace App\Actions\Agents;

use App\Enums\Approvals\ApprovalStatus;
use App\Enums\Workspaces\Permission;
use App\Models\Agents\Agent;
use App\Models\Agents\AgentConversation;
use App\Models\Approvals\Approval;
use App\Models\Auth\User;
use App\Models\Runtime\Session;
use App\Models\Runtime\ToolCall;
use App\Services\Agents\AgentHost;
use App\Services\Agents\Trust\AgentTrust;

/**
 * Trust the tool of an agent action a person approved with "remember", so it runs without asking next time.
 */
final readonly class RememberApprovedTool
{
    /**
     * Create a new action instance.
     */
    public function __construct(private AgentTrust $trust) {}

    /**
     * Handle the approved action; false when there is nothing the agent can be trusted with.
     */
    public function handle(Approval $approval): bool
    {
        if ($approval->status !== ApprovalStatus::Approved || ! $approval->remember_decision) {
            return false;
        }

        $approval->loadMissing(['decidedBy', 'workspace']);

        // Trusting a tool loosens the agent's policy, so being able to decide one call isn't enough.
        if (! $approval->decidedBy instanceof User || ! $approval->workspace->allows($approval->decidedBy, Permission::AgentPolicyManage)) {
            return false;
        }

        $call = ToolCall::query()->find($approval->subject_id);
        $agent = $call instanceof ToolCall ? $this->agent($call->session_id) : null;

        return $agent instanceof Agent && $this->trust->trust($agent, $call->tool);
    }

    /**
     * Get the agent a runtime session belongs to.
     */
    private function agent(string $sessionId): ?Agent
    {
        $session = Session::query()->where('host', AgentHost::KEY)->find($sessionId);

        if (! $session instanceof Session) {
            return null;
        }

        $agentId = AgentConversation::query()->whereKey($session->host_id)->value('agent_id');

        return Agent::query()->find(is_string($agentId) ? $agentId : $session->host_id);
    }
}
