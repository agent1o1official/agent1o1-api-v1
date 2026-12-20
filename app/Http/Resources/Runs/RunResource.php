<?php

declare(strict_types=1);

namespace App\Http\Resources\Runs;

use App\Models\Runs\NodeRun;
use App\Models\Runs\Run;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Show a run, with its steps when they are loaded, and the name of its workflow and agent when the controller set them.
 *
 * @mixin Run
 */
final class RunResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'workspace_id' => $this->workspace_id,
            'runnable_type' => $this->runnable_type,
            'runnable_id' => $this->runnable_id,
            'workflow_id' => $this->workflow_id,
            'workflow_name' => $this->owner('workflow_name'),
            'agent' => $this->owner('agent'),
            'workflow_version_id' => $this->workflow_version_id,
            'retried_from_run_id' => $this->retried_from_run_id,
            'parent_run_id' => $this->parent_run_id,
            'status' => $this->status->value,
            'trigger_type' => $this->trigger_type,
            'breakpoints' => $this->breakpoints ?? [],
            'step_through' => (bool) $this->step_through,
            'input' => $this->input,
            'output' => $this->output,
            'error' => $this->error,
            'node_runs' => NodeRunResource::collection($this->whenLoaded('nodeRuns')),
            'triggered_by' => $this->triggered_by,
            'loop_index' => $this->loop_index,
            'started_at' => $this->started_at,
            'finished_at' => $this->finished_at,
            'duration_ms' => $this->durationMs(),
            'agent_context' => $this->agent_context,
            'credits_accrued' => $this->credits_accrued,
            'total_credits_used' => $this->whenLoaded('nodeRuns', fn (): int => (int) $this->nodeRuns->sum(fn (NodeRun $nodeRun): int => $nodeRun->creditTransaction->credits ?? 0)),
            'created_at' => $this->created_at,
        ];
    }

    /** Get a detail of what the run belongs to, when the controller named it. */
    private function owner(string $key): mixed
    {
        $owner = $this->resource instanceof Run ? $this->resource->getAttributes()['owner'] ?? null : null;

        return is_array($owner) ? $owner[$key] ?? null : null;
    }
}
