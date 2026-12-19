<?php

declare(strict_types=1);

namespace App\Http\Resources\Agents;

use App\Models\Agents\AgentConversation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * An agent conversation; its messages are read through its runtime session.
 *
 * @mixin AgentConversation
 */
final class AgentConversationResource extends JsonResource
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
            'agent_id' => $this->agent_id,
            'version' => $this->whenLoaded('version', fn (): ?int => $this->version?->version),
            'source' => $this->source->value,
            'user_id' => $this->user_id,
            'runtime_session_id' => $this->runtime_session_id,
            'title' => $this->title,
            'autonomy' => $this->autonomy?->value,
            'test_mode' => $this->test_mode,
            'archived_at' => $this->archived_at,
            'last_message_at' => $this->last_message_at,
            'created_at' => $this->created_at,
        ];
    }
}
