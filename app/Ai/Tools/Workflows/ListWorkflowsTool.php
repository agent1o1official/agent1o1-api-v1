<?php

declare(strict_types=1);

namespace App\Ai\Tools\Workflows;

use App\Models\Workflows\Workflow;
use App\Services\Workflows\WorkflowInterface;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Builder;
use Laravel\Ai\Tools\Request;
use Override;

/** List the workspace's published workflows a subflow or loop can run. */
final class ListWorkflowsTool extends BuilderTool
{
    private const int LIMIT = 50;

    /** Get the tool's name. */
    #[Override]
    public function name(): string
    {
        return 'list_workflows';
    }

    /** Get the description of the tool's purpose. */
    public function description(): string
    {
        return "List this workspace's published workflows (id, name, description, the inputs a run takes and the outputs it returns): the workflow_id a subflow or loop node runs as its child workflow. A subflow's \"input\" is keyed by the child's input names, and its output by the child's output names. Pass 'search' to filter by name.";
    }

    /** Execute the tool. */
    public function handle(Request $request): string
    {
        return $this->answer(function () use ($request): string {
            $search = trim($this->optionalStringArgument($request, 'search') ?? '');

            $workflows = Workflow::query()
                ->where('workspace_id', $this->session->workspace_id)
                ->visible()
                ->whereNotNull('current_version_id')
                ->when($this->session->workflow_id !== null, fn (Builder $query): Builder => $query->whereKeyNot($this->session->workflow_id))
                ->when($search !== '', fn (Builder $query): Builder => $query->whereLike('name', '%'.addcslashes($search, '\\%_').'%'))
                ->orderBy('name')
                ->limit(self::LIMIT)
                ->with('currentVersion')
                ->get();

            if ($workflows->isEmpty()) {
                return $search === ''
                    ? "This workspace has no published workflows yet, so there is nothing a subflow or loop node can run. For repeating one node per item, use that node's Loop Mode (_loop) instead."
                    : "No published workflow matches [{$search}].";
            }

            $interface = resolve(WorkflowInterface::class);

            return $this->json($workflows->map(fn (Workflow $workflow): array => [
                'id' => $workflow->id,
                'name' => $workflow->name,
                'description' => $workflow->description,
                ...$interface->describe($workflow),
            ])->all());
        });
    }

    /**
     * Get the tool's schema definition.
     *
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return ['search' => $schema->string()->description('Optional text to match against workflow names.')];
    }
}
