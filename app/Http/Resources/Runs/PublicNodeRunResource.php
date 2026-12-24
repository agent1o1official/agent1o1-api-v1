<?php

declare(strict_types=1);

namespace App\Http\Resources\Runs;

use App\Models\Runs\NodeRun;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * Show a run's step to a public API caller, without the engine's own bookkeeping.
 *
 * @mixin NodeRun
 */
final class PublicNodeRunResource extends JsonResource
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
            'key' => $this->key,
            'type' => $this->type,
            'status' => $this->status->value,
            'output' => $this->output,
            'error' => $this->error,
            'attempt' => $this->attempt,
            'started_at' => $this->started_at,
            'finished_at' => $this->finished_at,
            'duration_ms' => $this->durationMs(),
            'credits_used' => $this->creditTransaction?->credits,
        ];
    }
}
