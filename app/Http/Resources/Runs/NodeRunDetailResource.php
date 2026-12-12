<?php

declare(strict_types=1);

namespace App\Http\Resources\Runs;

use App\Models\Runs\NodeRun;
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
            'max_attempts' => $this->max_attempts,
            'retry_delay_seconds' => $this->retry_delay_seconds,
            'awaiting_callback_until' => $this->callback_expires_at,
            'started_at' => $this->started_at,
            'finished_at' => $this->finished_at,
            'duration_ms' => $this->durationMs(),
            'credits_used' => $this->creditTransaction?->credits,
            'child_runs' => RunResource::collection($this->whenLoaded('childRuns')),
        ];
    }
}
