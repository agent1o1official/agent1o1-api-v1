<?php

declare(strict_types=1);

namespace App\Services\Agents\Versions;

use App\Data\Agents\AgentDefinition;
use App\Data\Agents\AgentSettings;
use App\Enums\Agents\AgentAutonomy;
use App\Models\Agents\Agent;
use App\Models\Agents\AgentConversation;
use App\Models\Agents\AgentTool;
use App\Models\Agents\AgentVersion;
use App\Services\Integrations\Nodes\Cast;

/** Fix an agent's draft as a snapshot, and read back what an agent is for a conversation: its version's snapshot, or its live draft. */
final readonly class AgentSnapshots
{
    /**
     * Take the draft as a snapshot.
     *
     * @return array<string, mixed>
     */
    public function draft(Agent $agent): array
    {
        return [
            'name' => $agent->name,
            'description' => $agent->description,
            'instructions' => $agent->instructions,
            'model_catalog_id' => $agent->model_catalog_id,
            'model_source' => $agent->model_source,
            'autonomy' => $agent->autonomy->value,
            'settings' => $agent->abilities()->toArray(),
            'tools' => $agent->tools()->orderBy('kind')->orderBy('ref')->get()->map(fn (AgentTool $tool): array => $tool->toSnapshot())->all(),
        ];
    }

    /** Get what a conversation's agent is: its pinned version, else the draft, acting as freely as the conversation says. */
    public function forConversation(AgentConversation $conversation): AgentDefinition
    {
        $version = $conversation->version;

        $agent = $version instanceof AgentVersion ? $this->fromVersion($version) : $this->fromDraft($conversation->agent);

        return $conversation->autonomy === null ? $agent : $agent->acting($conversation->autonomy);
    }

    /** Get what an agent is when another agent hands it a task: its published version, else its draft. */
    public function forAgent(Agent $agent): AgentDefinition
    {
        $version = $agent->currentVersion;

        return $version instanceof AgentVersion ? $this->fromVersion($version) : $this->fromDraft($agent);
    }

    /** Read a version's snapshot. */
    public function fromVersion(AgentVersion $version): AgentDefinition
    {
        return $this->definition($version->agent_id, $version->snapshot, $version->version);
    }

    /** Read the live draft. */
    public function fromDraft(Agent $agent): AgentDefinition
    {
        return $this->definition($agent->id, $this->draft($agent));
    }

    /**
     * Build a definition from a snapshot.
     *
     * @param  array<string, mixed>  $snapshot
     */
    private function definition(string $agentId, array $snapshot, ?int $version = null): AgentDefinition
    {
        $tools = [];

        foreach (Cast::rows($snapshot['tools'] ?? []) as $tool) {
            $exposed = $tool['exposed_fields'] ?? null;
            $tools[] = [
                'kind' => Cast::string($tool['kind'] ?? ''),
                'ref' => Cast::string($tool['ref'] ?? ''),
                'config' => is_array($tool['config'] ?? null) ? Cast::array($tool['config']) : null,
                'exposed_fields' => is_array($exposed) ? Cast::strings($exposed) : null,
                'rule' => is_array($tool['rule'] ?? null) ? Cast::array($tool['rule']) : null,
            ];
        }

        return new AgentDefinition(
            agentId: $agentId,
            name: Cast::string($snapshot['name'] ?? ''),
            description: is_string($snapshot['description'] ?? null) ? $snapshot['description'] : null,
            instructions: is_string($snapshot['instructions'] ?? null) ? $snapshot['instructions'] : null,
            modelCatalogId: is_string($snapshot['model_catalog_id'] ?? null) ? $snapshot['model_catalog_id'] : null,
            autonomy: AgentAutonomy::tryFrom(Cast::string($snapshot['autonomy'] ?? '')) ?? AgentAutonomy::Ask,
            tools: $tools,
            version: $version,
            settings: AgentSettings::from(Cast::array($snapshot['settings'] ?? [])),
            modelSource: is_array($snapshot['model_source'] ?? null) ? Cast::array($snapshot['model_source']) : null,
        );
    }
}
