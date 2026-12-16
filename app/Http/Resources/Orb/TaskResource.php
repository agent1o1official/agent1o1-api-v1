<?php

declare(strict_types=1);

namespace App\Http\Resources\Orb;

use App\Models\Orb\Task;
use App\Services\Orb\Tasks\TaskSchedules;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * An Orb task, with its steps and schedule when loaded.
 *
 * @mixin Task
 */
final class TaskResource extends JsonResource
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
            'title' => $this->title,
            'instructions' => $this->instructions,
            'status' => $this->status->value,
            'needs_input' => $this->needs_input,
            'origin' => $this->origin->value,
            'preset' => $this->preset?->value,
            'quiet' => $this->quiet,
            'options' => $this->options,
            'thread_id' => $this->thread_id,
            'steps' => TaskStepResource::collection($this->whenLoaded('steps')),
            'schedule' => $this->when($this->relationLoaded('trigger'), fn (): ?array => $this->resource instanceof Task ? resolve(TaskSchedules::class)->describe($this->resource) : null),
            'event' => $this->when($this->relationLoaded('trigger'), fn (): ?array => $this->resource instanceof Task ? resolve(TaskSchedules::class)->describeEvent($this->resource) : null),
            'last_run_at' => $this->last_run_at,
            'completed_at' => $this->completed_at,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
