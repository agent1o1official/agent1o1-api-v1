<?php

declare(strict_types=1);

namespace App\Http\Resources\Runs;

use App\Models\Runs\NodeRun;
use App\Models\Runs\Run;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * Show a run to a public API caller; this shape stays stable within a version.
 *
 * @mixin Run
 */
final class PublicRunResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    #[Override]
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'workflow_id' => $this->workflow_id,
            'status' => $this->status->value,
            'trigger_type' => $this->trigger_type,
            'input' => $this->input,
            'output' => $this->output,
            'error' => $this->error,
            'loop_index' => $this->loop_index,
            'started_at' => $this->started_at,
            'finished_at' => $this->finished_at,
            'duration_ms' => $this->durationMs(),
            'total_credits_used' => (int) $this->nodeRuns->sum(fn (NodeRun $nodeRun): int => $nodeRun->creditTransaction->credits ?? 0),
            'created_at' => $this->created_at,
        ];
    }
}
