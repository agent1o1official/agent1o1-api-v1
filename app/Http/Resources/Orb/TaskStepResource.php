<?php

declare(strict_types=1);

namespace App\Http\Resources\Orb;

use App\Models\Orb\TaskStep;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * A task's step.
 *
 * @mixin TaskStep
 */
final class TaskStepResource extends JsonResource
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
            'position' => $this->position,
            'done' => $this->done_at !== null,
            'done_at' => $this->done_at,
        ];
    }
}
