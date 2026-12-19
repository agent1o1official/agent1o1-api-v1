<?php

declare(strict_types=1);

namespace App\Http\Resources\Orb;

use App\Models\Orb\Message;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * A message in an Orb thread.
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
            'thread_id' => $this->thread_id,
            'role' => $this->role->value,
            'kind' => $this->kind->value,
            'content' => $this->content,
            'card' => $this->card,
            'attachments' => $this->attachments ?? [],
            'source' => $this->source,
            'runtime_turn_id' => $this->runtime_turn_id,
            'failed' => $this->failed,
            'created_at' => $this->created_at,
        ];
    }
}
