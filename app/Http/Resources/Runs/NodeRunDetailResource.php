<?php

declare(strict_types=1);

namespace App\Http\Resources\Runs;

use App\Enums\Workspaces\Permission;
use App\Models\Auth\User;
use App\Models\Runs\NodeRun;
use App\Models\Workspaces\Workspace;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Show a step in full: input, output, usage, attempts, and the runs it started.
 *
 * @mixin NodeRun
 */
final class NodeRunDetailResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $workspace = $request->route('workspace');
        $user = $request->user();
        // Calling the URL moves the run on, so only those who may start runs see it.
        $mayResume = $this->type === 'wait' && $this->callback_token !== null && $workspace instanceof Workspace && $user instanceof User && $workspace->allows($user, Permission::RunTrigger);

        return [
            'id' => $this->id,
            'run_id' => $this->run_id,
            'key' => $this->key,
            'type' => $this->type,
            'status' => $this->status->value,
            'input' => $this->input,
            'output' => $this->output,
            'usage' => $this->usage,
            'state' => $this->state,
            'error' => $this->error,
            'attempt' => $this->attempt,
            'carried_over' => $this->carried_over,
            'max_attempts' => $this->max_attempts,
            'retry_delay_seconds' => $this->retry_delay_seconds,
            'awaiting_callback_until' => $this->callback_expires_at,
            'callback_url' => $this->when($mayResume, fn (): string => route('hooks.wait-callback', ['token' => $this->callback_token])),
            'started_at' => $this->started_at,
            'finished_at' => $this->finished_at,
            'duration_ms' => $this->durationMs(),
            'credits_used' => $this->creditTransaction?->credits,
            'child_runs' => RunResource::collection($this->whenLoaded('childRuns')),
        ];
    }
}
