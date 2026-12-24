<?php

declare(strict_types=1);

namespace App\Http\Resources\Runtime;

use App\Models\Runtime\ToolCall;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * A tool call a turn made.
 *
 * @mixin ToolCall
 */
final class ToolCallResource extends JsonResource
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
            'tool_call_id' => $this->tool_call_id,
            'tool' => $this->tool,
            'arguments' => $this->arguments,
            'result' => $this->result,
            'status' => $this->status->value,
            'started_at' => $this->started_at,
            'finished_at' => $this->finished_at,
        ];
    }
}
