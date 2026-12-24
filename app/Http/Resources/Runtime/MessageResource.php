<?php

declare(strict_types=1);

namespace App\Http\Resources\Runtime;

use App\Models\Runtime\Message;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * A session message.
 *
 * @mixin Message
 */
final class MessageResource extends JsonResource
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
            'turn_id' => $this->turn_id,
            'role' => $this->role->value,
            'content' => $this->content,
            'tool_calls' => $this->tool_calls,
            'attachments' => $this->attachments ?? [],
            'skill_id' => $this->meta['skill_id'] ?? null,
            'reasoning' => $this->meta['reasoning'] ?? null,
            'step_limit' => $this->reachedStepLimit(),
            'citations' => $this->citations ?? [],
            'created_at' => $this->created_at,
        ];
    }
}
