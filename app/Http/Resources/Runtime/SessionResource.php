<?php

declare(strict_types=1);

namespace App\Http\Resources\Runtime;

use App\Models\Runtime\Session;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * A runtime session, with its messages and turns when loaded.
 *
 * @mixin Session
 */
final class SessionResource extends JsonResource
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
            'host' => $this->host,
            'host_id' => $this->host_id,
            'title' => $this->title,
            'messages' => MessageResource::collection($this->whenLoaded('messages')),
            'turns' => TurnResource::collection($this->whenLoaded('turns')),
            'last_activity_at' => $this->last_activity_at,
            'created_at' => $this->created_at,
        ];
    }
}
