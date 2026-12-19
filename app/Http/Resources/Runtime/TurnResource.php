<?php

declare(strict_types=1);

namespace App\Http\Resources\Runtime;

use App\Models\Runtime\Turn;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * A turn, with its tool calls when loaded.
 *
 * @mixin Turn
 */
final class TurnResource extends JsonResource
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
            'user_message_id' => $this->user_message_id,
            'reply_message_id' => $this->reply_message_id,
            'status' => $this->status->value,
            'credits' => $this->credits,
            'error_code' => $this->error_code?->value,
            'error' => $this->error,
            'tool_calls' => ToolCallResource::collection($this->whenLoaded('toolCalls')),
            'started_at' => $this->started_at,
            'finished_at' => $this->finished_at,
            'created_at' => $this->created_at,
        ];
    }
}
