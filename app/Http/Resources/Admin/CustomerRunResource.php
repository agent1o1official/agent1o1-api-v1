<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Models\Runs\Run;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * A run as super admins see it, without its input or output.
 *
 * @mixin Run
 */
final class CustomerRunResource extends JsonResource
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
            'status' => $this->status->value,
            'workspace' => $this->whenLoaded('workspace', fn (): array => ['id' => $this->workspace->id, 'name' => $this->workspace->name]),
            'runnable_type' => $this->getAttribute('runnable_type'),
            'workflow_id' => $this->getAttribute('workflow_id'),
            'trigger_type' => $this->getAttribute('trigger_type'),
            'triggered_by' => $this->getAttribute('triggered_by'),
            'parent_run_id' => $this->parent_run_id,
            'retried_from_run_id' => $this->getAttribute('retried_from_run_id'),
            'error' => $this->error,
            'started_at' => $this->started_at,
            'finished_at' => $this->finished_at,
            'created_at' => $this->created_at,
        ];
    }
}
