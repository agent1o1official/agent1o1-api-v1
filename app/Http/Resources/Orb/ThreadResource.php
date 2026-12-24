<?php

declare(strict_types=1);

namespace App\Http\Resources\Orb;

use App\Models\Orb\Thread;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * An Orb thread.
 *
 * @mixin Thread
 */
final class ThreadResource extends JsonResource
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
            'kind' => $this->kind->value,
            'title' => $this->title,
            'notes' => $this->notes,
            'runtime_session_id' => $this->runtime_session_id,
            'archived_at' => $this->archived_at,
            'last_message_at' => $this->last_message_at,
            'expires_at' => $this->expires_at,
            'created_at' => $this->created_at,
        ];
    }
}
