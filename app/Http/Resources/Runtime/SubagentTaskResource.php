<?php

declare(strict_types=1);

namespace App\Http\Resources\Runtime;

use App\Enums\Runtime\SubagentTaskStatus;
use App\Models\Runtime\SubagentTask;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * A task handed to a sub-agent, with what it is doing now.
 *
 * @mixin SubagentTask
 */
final class SubagentTaskResource extends JsonResource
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
            'session_id' => $this->session_id,
            'target' => $this->target,
            'task' => $this->task,
            'status' => $this->status->value,
            'current_tool' => $this->status === SubagentTaskStatus::Running ? $this->getAttribute('current_tool') : null,
            'result' => $this->result,
            'error' => $this->error,
            'finished_at' => $this->finished_at,
            'created_at' => $this->created_at,
        ];
    }
}
