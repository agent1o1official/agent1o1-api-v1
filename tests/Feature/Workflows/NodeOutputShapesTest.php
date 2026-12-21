<?php

declare(strict_types=1);

use App\Ai\Tools\Workflows\InspectNodeOutputTool;
use App\Enums\Runs\NodeRunStatus;
use App\Models\Auth\User;
use App\Models\Runs\Run;
use App\Models\Workflows\WorkflowBuilderSession;
use App\Models\Workspaces\Workspace;
use App\Services\Workflows\Diagnostics\NodeOutputShapes;
use App\Services\Workflows\Diagnostics\OutputSchemaInferrer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Str;
use Laravel\Ai\Tools\Request;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->workspace = Workspace::factory()->create();
});

/**
 * Record a finished step of a type with its output, in a run of the workspace.
 *
 * @param  array<string, mixed>  $output
 */
function finishedStep(Workspace $workspace, string $type, array $output): void
{
    Run::query()->create(['workspace_id' => $workspace->id, 'runnable_type' => Run::WORKFLOW_RUNNABLE, 'runnable_id' => (string) Str::uuid()])
        ->nodeRuns()->create(['key' => 'step', 'type' => $type, 'status' => NodeRunStatus::Completed, 'output' => $output, 'finished_at' => now()]);
}

it('infers field types across samples without keeping any values', function (): void {
    $schema = resolve(OutputSchemaInferrer::class)->infer([
        ['id' => 1, 'email' => 'a@example.com', 'tags' => ['vip'], 'profile' => ['name' => 'Ada']],
        ['id' => 2, 'email' => null, 'tags' => [], 'profile' => ['name' => 'Bob', 'age' => 36]],
    ]);

    expect($schema)->toBe([
        'id' => ['type' => 'integer'],
        'email' => ['type' => 'string'],
        'tags' => ['type' => 'array', 'items' => ['type' => 'string']],
        'profile' => ['type' => 'object', 'properties' => ['name' => ['type' => 'string'], 'age' => ['type' => 'integer']]],
    ])
        ->and(json_encode($schema))->not->toContain('Ada')->not->toContain('example.com');
});

it("learns a node type's output shape from the workspace's own runs only", function (): void {
    finishedStep($this->workspace, 'call_api', ['status_code' => 200, 'body' => ['ok' => true]]);
    finishedStep(Workspace::factory()->create(), 'call_api', ['secret_field' => 'x']);

    $shapes = resolve(NodeOutputShapes::class);

    expect(array_keys($shapes->schemaFor($this->workspace, 'call_api') ?? []))->toBe(['status_code', 'body'])
        ->and($shapes->schemaFor($this->workspace, 'transform'))->toBeNull();
});

it("lets the builder inspect a draft node's known output fields", function (): void {
    $session = WorkflowBuilderSession::query()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->workspace->owner_id,
        'draft_graph' => ['nodes' => [['key' => 'fetch', 'type' => 'call_api', 'config' => []]], 'edges' => []],
    ]);
    finishedStep($this->workspace, 'call_api', ['status_code' => 200]);
    $tool = new InspectNodeOutputTool($session);

    expect(json_decode($tool->handle(new Request(['key' => 'fetch'])), true))->toBe(['type' => 'call_api', 'known' => true, 'fields' => ['status_code' => ['type' => 'integer']]])
        ->and(json_decode($tool->handle(new Request(['type' => 'transform'])), true)['known'])->toBeFalse()
        ->and($tool->handle(new Request(['key' => 'ghost'])))->toContain('read_draft');
});

it("authorizes a builder session's channel for members of its workspace only", function (): void {
    $session = WorkflowBuilderSession::query()->create(['workspace_id' => $this->workspace->id, 'user_id' => $this->workspace->owner_id]);
    $other = Workspace::factory()->create(['owner_id' => $this->workspace->owner_id]);
    $authorize = Broadcast::driver()->getChannels()->get('workspaces.{workspace}.workflow-builder-sessions.{session}');

    expect($authorize($this->workspace->owner, $this->workspace->id, $session->id))->toBeTrue()
        ->and($authorize(User::factory()->create(), $this->workspace->id, $session->id))->toBeFalse()
        ->and($authorize($this->workspace->owner, $other->id, $session->id))->toBeFalse();
});
