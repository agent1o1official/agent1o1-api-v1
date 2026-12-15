<?php

declare(strict_types=1);

namespace App\Services\Agents\Trust;

use App\Ai\Tools\Agents\PlaybookTool;
use App\Enums\Agents\AgentToolKind;
use App\Enums\Runtime\ToolCallStatus;
use App\Models\Agents\Agent;
use App\Models\Agents\AgentConversation;
use App\Models\Runtime\Session;
use App\Models\Runtime\ToolCall;
use App\Models\Workflows\Workflow;
use App\Services\Agents\AgentHost;
use App\Services\Integrations\Nodes\Cast;

/**
 * Loosening an agent's approvals on evidence: tools a person keeps approving unchanged can be trusted to run without asking.
 *
 * Only the agent's app steps and Playbooks can be trusted, never its own
 * built-in tools. Trust is kept on the agent itself rather than its versions,
 * so it takes effect at once and survives publishing. A read-only agent and
 * an eval case still never act.
 */
final readonly class AgentTrust
{
    /** How many unchanged approvals, with no rejection, make a suggestion. */
    public const int SUGGEST_AFTER_APPROVALS = 5;

    public const int WINDOW_DAYS = 30;

    /**
     * Get the tools the agent runs without asking.
     *
     * @return list<string>
     */
    public function trusted(Agent $agent): array
    {
        $trusted = $agent->settings['trusted_tools'] ?? [];

        return is_array($trusted) ? array_values(array_filter($trusted, is_string(...))) : [];
    }

    /** Determine whether a tool may run without asking. */
    public function allows(string $agentId, string $tool): bool
    {
        $agent = Agent::query()->find($agentId);

        return $agent instanceof Agent && in_array($tool, $this->trusted($agent), true);
    }

    /**
     * Suggest tools a person approved unchanged at least five times in the last 30 days, and never rejected.
     *
     * @return list<array{tool: string, approvals: int}>
     */
    public function suggestions(Agent $agent): array
    {
        $trustable = $this->trustableTools($agent);
        $calls = ToolCall::query()->with('approval')->whereIn('session_id', $this->sessions($agent->id))->whereNotNull('approval_id')
            ->whereIn('tool', $trustable)->where('created_at', '>=', now()->subDays(self::WINDOW_DAYS))->get(['tool', 'status', 'approval_id']);
        $suggestions = [];

        foreach ($calls->groupBy('tool') as $tool => $group) {
            if (in_array($tool, $this->trusted($agent), true) || $group->contains(fn (ToolCall $call): bool => $call->status === ToolCallStatus::Rejected)) {
                continue;
            }

            $approved = $group->filter(fn (ToolCall $call): bool => in_array($call->status, [ToolCallStatus::Approved, ToolCallStatus::Succeeded], true) && ($call->approval->decision_inputs ?? []) === [] && $call->approval?->edited_arguments === null)->count();

            if ($approved >= self::SUGGEST_AFTER_APPROVALS) {
                $suggestions[] = ['tool' => (string) $tool, 'approvals' => $approved];
            }
        }

        return $suggestions;
    }

    /** Let a tool run without asking; false when the agent has no such tool. */
    public function trust(Agent $agent, string $tool): bool
    {
        if (! in_array($tool, $this->trustableTools($agent), true)) {
            return false;
        }

        $agent->update(['settings' => [...$agent->settings ?? [], 'trusted_tools' => array_values(array_unique([...$this->trusted($agent), $tool]))]]);

        return true;
    }

    /** Make a tool ask again. */
    public function revoke(Agent $agent, string $tool): void
    {
        $agent->update(['settings' => [...$agent->settings ?? [], 'trusted_tools' => array_values(array_diff($this->trusted($agent), [$tool]))]]);
    }

    /**
     * Get the names, as the runtime calls them, of the agent's app steps and Playbooks.
     *
     * @return list<string>
     */
    private function trustableTools(Agent $agent): array
    {
        $nodes = $agent->tools()->where('kind', AgentToolKind::Node)->pluck('ref')->all();
        $playbooks = Workflow::query()->where('workspace_id', $agent->workspace_id)->whereKey($agent->tools()->where('kind', AgentToolKind::Playbook)->pluck('ref'))->pluck('name')
            ->map(fn (mixed $name): string => PlaybookTool::nameFor(is_string($name) ? $name : ''))->all();

        return array_values(array_filter([...$nodes, ...$playbooks], is_string(...)));
    }

    /**
     * Get the ids of an agent's runtime sessions.
     *
     * @return list<string>
     */
    public function sessions(string $agentId): array
    {
        $hosts = [$agentId, ...AgentConversation::query()->where('agent_id', $agentId)->pluck('id')->all()];

        return Cast::strings(Session::query()->where('host', AgentHost::KEY)->whereIn('host_id', $hosts)->pluck('id')->all());
    }
}
