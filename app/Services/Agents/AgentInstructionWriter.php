<?php

declare(strict_types=1);

namespace App\Services\Agents;

use App\Ai\Agents\Agents\AgentInstructionsAgent;
use App\Ai\Tools\Agents\PlaybookTool;
use App\Data\Ai\AiCallRequest;
use App\Data\Integrations\NodeDescriptor;
use App\Enums\Agents\AgentToolKind;
use App\Exceptions\Ai\ModelUnavailable;
use App\Exceptions\Billing\InsufficientCredits;
use App\Models\Agents\Agent;
use App\Models\Agents\AgentTool;
use App\Models\Ai\ModelCatalog;
use App\Models\Auth\User;
use App\Models\Skills\Skill;
use App\Models\Workflows\Workflow;
use App\Services\Ai\Calls\AiCalls;
use App\Services\Billing\Credits\CreditGate;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Registry\NodeRegistry;
use Laravel\Ai\Responses\StructuredAgentResponse;

/**
 * Suggest better instructions for an agent from its purpose and tools, and the change a member asks for.
 *
 * Nothing is saved: the member reviews the suggestion and saves it to the
 * draft like any other edit. The call is charged to the workspace.
 */
final readonly class AgentInstructionWriter
{
    public function __construct(private AiCalls $calls, private AgentHost $host, private CreditGate $creditGate, private NodeRegistry $nodes) {}

    /**
     * Suggest them.
     *
     * @return array{instructions: string, summary: string}
     *
     * @throws InsufficientCredits
     * @throws ModelUnavailable
     */
    public function suggest(Agent $agent, User $member, ?string $current, ?string $change, ?ModelCatalog $model): array
    {
        $this->creditGate->assertCanSpend($agent->workspace);

        $outcome = $this->calls->run(
            new AiCallRequest($agent->workspace, 'agent_instructions', userId: $member->id, model: $model->slug ?? $this->host->modelFor($agent->workspace_id, $agent->model_catalog_id), reason: 'Agent instructions'),
            fn (array $providers): StructuredAgentResponse => new AgentInstructionsAgent()->prompt($this->prompt($agent, $current ?? $agent->instructions, $change), provider: $providers),
        );
        $result = $outcome->result->toArray();

        return ['instructions' => Cast::string($result['instructions'] ?? ''), 'summary' => Cast::string($result['summary'] ?? '')];
    }

    /** Describe the agent for the writer. */
    private function prompt(Agent $agent, ?string $current, ?string $change): string
    {
        return implode("\n\n", array_filter([
            "Name: {$agent->name}",
            filled($agent->description) ? "Purpose: {$agent->description}" : null,
            "Current instructions:\n".(filled($current) ? $current : '(none)'),
            "Tools it can use:\n".$this->tools($agent),
            filled($change) ? "Requested change: {$change}" : null,
        ]));
    }

    /** List the agent's tools by the names it calls them. */
    private function tools(Agent $agent): string
    {
        $lines = [];

        foreach ($agent->tools()->get() as $tool) {
            $lines[] = $this->line($agent, $tool);
        }

        return $lines === [] ? '(none)' : implode("\n", array_filter($lines));
    }

    /** Describe one tool. */
    private function line(Agent $agent, AgentTool $tool): ?string
    {
        $ref = Cast::string($tool->getAttribute('ref'));

        return match ($tool->kind) {
            AgentToolKind::Node => ($descriptor = $this->nodes->descriptor($ref)) instanceof NodeDescriptor ? "- {$ref}: {$descriptor->name}. {$descriptor->description}" : null,
            AgentToolKind::Playbook => ($workflow = Workflow::query()->where('workspace_id', $agent->workspace_id)->find($ref)) === null ? null : '- '.(PlaybookTool::names($agent->workspace_id, Cast::strings($agent->tools()->where('kind', AgentToolKind::Playbook)->pluck('ref')->all()))[$ref] ?? 'playbook').": runs the Playbook \"{$workflow->name}\".",
            AgentToolKind::Skill => ($skill = Skill::query()->where('workspace_id', $agent->workspace_id)->find($ref)) === null ? null : "- use_skill ({$skill->name}): follows that skill's steps.",
            AgentToolKind::Knowledge => '- search_knowledge and read_knowledge: look things up in the workspace knowledge it was given.',
            AgentToolKind::Subagent => ($subagent = Agent::query()->where('workspace_id', $agent->workspace_id)->find($ref)) === null ? null : "- invoke_subagent ({$subagent->name}): hands it a task.",
        };
    }
}
