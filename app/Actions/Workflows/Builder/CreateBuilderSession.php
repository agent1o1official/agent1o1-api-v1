<?php

declare(strict_types=1);

namespace App\Actions\Workflows\Builder;

use App\Exceptions\Workflows\BuilderConflict;
use App\Models\Auth\User;
use App\Models\Workflows\Workflow;
use App\Models\Workflows\WorkflowBuilderSession;
use App\Models\Workspaces\Workspace;
use App\Services\Workflows\Builder\DraftEditor;

/** Start a builder session, empty or opened on a workflow's draft, which becomes its first snapshot. */
final readonly class CreateBuilderSession
{
    public function __construct(private DraftEditor $editor) {}

    /**
     * Create it.
     *
     * @throws BuilderConflict
     */
    public function handle(Workspace $workspace, User $user, ?string $title = null, ?Workflow $workflow = null): WorkflowBuilderSession
    {
        $session = WorkflowBuilderSession::query()->create([
            'workspace_id' => $workspace->id,
            'user_id' => $user->id,
            'workflow_id' => $workflow?->id,
            'workflow_graph_hash' => $workflow?->graphFingerprint(),
            'title' => filled($title) ? $title : ($workflow->name ?? WorkflowBuilderSession::DEFAULT_TITLE),
            'last_activity_at' => now(),
        ]);

        if ($workflow instanceof Workflow) {
            $graph = $workflow->editorGraph();
            $this->editor->seed($session, [
                'nodes' => array_map(fn (array $node): array => ['key' => $node['key'], 'type' => $node['type'], 'config' => $node['config'], 'position' => $node['position'] ?? null], $graph['nodes']),
                'edges' => $graph['edges'],
            ], $user, "Loaded from {$workflow->name}");
        }

        return $session;
    }
}
