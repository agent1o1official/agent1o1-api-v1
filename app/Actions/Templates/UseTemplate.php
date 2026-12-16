<?php

declare(strict_types=1);

namespace App\Actions\Templates;

use App\Actions\Agents\CreateAgent;
use App\Actions\Pages\CreatePage;
use App\Actions\Workflows\CreateWorkflow;
use App\Actions\Workflows\ReplaceWorkflowGraph;
use App\Data\Agents\AgentSettings;
use App\Enums\Agents\AgentAutonomy;
use App\Enums\Agents\AgentToolKind;
use App\Enums\Templates\TemplateType;
use App\Exceptions\Templates\TemplateNotUsable;
use App\Models\Agents\Agent;
use App\Models\Auth\User;
use App\Models\Pages\Page;
use App\Models\Skills\Skill;
use App\Models\Templates\Template;
use App\Models\Workflows\Workflow;
use App\Models\Workspaces\Workspace;
use App\Services\Ai\Catalog\WorkspaceModels;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Registry\NodeRegistry;
use Illuminate\Support\Facades\DB;

/**
 * Make a Playbook, an agent or a page from a template, in the workspace using it.
 *
 * An agent keeps only what exists here: Playbooks, skills and sub-agents from
 * elsewhere are dropped, and app steps wait for an account to be picked. A
 * page needs one of the workspace's Playbooks to run, and is wired to its
 * inputs and outputs.
 */
final readonly class UseTemplate
{
    public function __construct(
        private CreateWorkflow $createWorkflow,
        private ReplaceWorkflowGraph $replaceGraph,
        private CreateAgent $createAgent,
        private CreatePage $createPage,
        private WorkspaceModels $models,
        private NodeRegistry $nodes,
    ) {}

    /**
     * Use it.
     *
     * @param  array{name?: ?string, folder_id?: ?string, workflow_id?: ?string}  $options
     *
     * @throws TemplateNotUsable
     */
    public function handle(Template $template, Workspace $workspace, User $user, array $options = []): Workflow|Agent|Page
    {
        if (! $template->isVisibleTo($workspace)) {
            throw new TemplateNotUsable('That template isn\'t available here.');
        }

        $name = filled($options['name'] ?? null) ? (string) $options['name'] : $template->name;

        $made = DB::transaction(fn (): Workflow|Agent|Page => match ($template->type) {
            TemplateType::Workflow => $this->workflow($template, $workspace, $user, $name, $options['folder_id'] ?? null),
            TemplateType::Agent => $this->agent($template, $workspace, $user, $name),
            TemplateType::Page => $this->page($template, $workspace, $user, $name, $options['workflow_id'] ?? null),
        });

        $template->increment('usage_count');

        return $made;
    }

    /** Make a Playbook with the template's graph. */
    private function workflow(Template $template, Workspace $workspace, User $user, string $name, ?string $folderId): Workflow
    {
        $workflow = $this->createWorkflow->handle($workspace, array_filter(['name' => $name, 'description' => $template->description, 'folder_id' => $folderId, 'input_schema' => is_array($template->content['input_schema'] ?? null) ? $template->content['input_schema'] : null], fn (mixed $value): bool => $value !== null), $user);
        $this->replaceGraph->handle($workflow, $this->graph(Cast::array($template->content['graph'] ?? [])));

        return $workflow;
    }

    /**
     * Read a template's graph into the shape a Playbook's draft takes.
     *
     * @param  array<string, mixed>  $graph
     *
     * @return array{nodes: list<array{key: string, type: string, config: array<string, mixed>, position: ?array<string, mixed>}>, edges: list<array{from: string, to: string, condition: ?string}>}
     */
    private function graph(array $graph): array
    {
        return [
            'nodes' => array_map(fn (array $node): array => ['key' => Cast::string($node['key'] ?? ''), 'type' => Cast::string($node['type'] ?? ''), 'config' => Cast::array($node['config'] ?? []), 'position' => is_array($node['position'] ?? null) ? Cast::array($node['position']) : null], Cast::rows($graph['nodes'] ?? [])),
            'edges' => array_map(fn (array $edge): array => ['from' => Cast::string($edge['from'] ?? ''), 'to' => Cast::string($edge['to'] ?? ''), 'condition' => is_string($edge['condition'] ?? null) ? $edge['condition'] : null], Cast::rows($graph['edges'] ?? [])),
        ];
    }

    /** Make an agent with what of the template's tools exist here. */
    private function agent(Template $template, Workspace $workspace, User $user, string $name): Agent
    {
        $content = $template->content;
        $model = is_string($content['model_catalog_id'] ?? null) && $this->models->allows($workspace->id, $content['model_catalog_id']) ? $content['model_catalog_id'] : null;

        $agent = $this->createAgent->handle($workspace, $user, $name, [
            'description' => is_string($content['description'] ?? null) ? $content['description'] : $template->description,
            'instructions' => is_string($content['instructions'] ?? null) ? $content['instructions'] : null,
            'model_catalog_id' => $model,
            'autonomy' => AgentAutonomy::tryFrom(Cast::string($content['autonomy'] ?? '')) ?? AgentAutonomy::Ask,
            'settings' => AgentSettings::from(Cast::array($content['settings'] ?? []))->toArray(),
            'icon' => is_string($content['icon'] ?? null) ? $content['icon'] : $template->icon,
            'color' => is_string($content['color'] ?? null) ? $content['color'] : $template->color,
        ]);

        foreach (Cast::rows($content['tools'] ?? []) as $tool) {
            $kind = AgentToolKind::tryFrom(Cast::string($tool['kind'] ?? ''));
            $ref = Cast::string($tool['ref'] ?? '');

            if ($kind !== null && $this->existsHere($kind, $ref, $workspace)) {
                $agent->tools()->create(['kind' => $kind, 'ref' => $ref, 'config' => is_array($tool['config'] ?? null) ? $tool['config'] : null, 'exposed_fields' => is_array($tool['exposed_fields'] ?? null) ? $tool['exposed_fields'] : null, 'rule' => is_array($tool['rule'] ?? null) ? $tool['rule'] : null]);
            }
        }

        return $agent;
    }

    /**
     * Make a page for one of the workspace's Playbooks.
     *
     * @throws TemplateNotUsable
     */
    private function page(Template $template, Workspace $workspace, User $user, string $name, ?string $workflowId): Page
    {
        $workflow = $workflowId === null ? null : Workflow::query()->where('workspace_id', $workspace->id)->find($workflowId);

        if (! $workflow instanceof Workflow) {
            throw new TemplateNotUsable('Pick the Playbook this page runs.');
        }

        return $this->createPage->handle($workflow, $user, $name, $template->description, $template->content);
    }

    /** Determine whether what an agent tool names exists in the workspace. */
    private function existsHere(AgentToolKind $kind, string $ref, Workspace $workspace): bool
    {
        return match ($kind) {
            AgentToolKind::Node => $this->nodes->has($ref),
            AgentToolKind::Knowledge => $ref !== '',
            AgentToolKind::Playbook => Workflow::query()->where('workspace_id', $workspace->id)->whereKey($ref)->exists(),
            AgentToolKind::Skill => Skill::query()->where('workspace_id', $workspace->id)->whereKey($ref)->exists(),
            AgentToolKind::Subagent => Agent::query()->where('workspace_id', $workspace->id)->whereKey($ref)->exists(),
        };
    }
}
