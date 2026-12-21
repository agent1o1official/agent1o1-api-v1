<?php

declare(strict_types=1);

use App\Actions\Workflows\PublishWorkflow;
use App\Actions\Workflows\ReplaceWorkflowGraph;
use App\Exceptions\Workflows\WorkflowInvalid;
use App\Models\Integrations\CustomNode;
use App\Models\Integrations\NodeCategory;
use App\Models\Workflows\Workflow;
use App\Models\Workspaces\Workspace;
use App\Services\Integrations\Registry\NodeRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    syncSetup('app-node-categories');
    $this->workspace = Workspace::factory()->create();
    Passport::actingAs($this->workspace->owner);
    CustomNode::query()->create(['workspace_id' => $this->workspace->id, 'category_id' => NodeCategory::query()->where('slug', 'custom')->sole()->id, 'name' => 'Lead Score', 'type' => 'lead_score', 'config_schema' => ['type' => 'object']]);
});

it('reports a custom node type as one that cannot run yet', function (): void {
    expect(resolve(NodeRegistry::class)->has('lead_score'))->toBeFalse();
});

it('refuses to publish a graph with a custom node instead of failing when it runs', function (): void {
    $workflow = Workflow::query()->create(['workspace_id' => $this->workspace->id, 'name' => 'Flow', 'slug' => 'flow']);
    resolve(ReplaceWorkflowGraph::class)->handle($workflow, ['nodes' => [['key' => 'a', 'type' => 'lead_score', 'config' => []]], 'edges' => []]);

    expect(fn (): mixed => resolve(PublishWorkflow::class)->handle($workflow))->toThrow(WorkflowInvalid::class)
        ->and($workflow->refresh()->current_version_id)->toBeNull();
});

it('refuses to give an agent a custom node as a tool', function (): void {
    $agent = $this->postJson("/api/v1/workspaces/{$this->workspace->id}/agents", ['name' => 'Helper', 'instructions' => 'Help.'])->json('data.agent.id');

    $this->postJson("/api/v1/workspaces/{$this->workspace->id}/agents/{$agent}/tools", ['kind' => 'node', 'ref' => 'lead_score'])->assertUnprocessable();
});
