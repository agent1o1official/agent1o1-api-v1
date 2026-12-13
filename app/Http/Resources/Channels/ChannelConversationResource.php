<?php

declare(strict_types=1);

namespace App\Http\Resources\Channels;

use App\Models\Channels\ChannelConversation;
use App\Models\Channels\ChannelIdentity;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * A conversation on an account, with who it is with and, when loaded, its messages.
 *
 * @mixin ChannelConversation
 */
final class ChannelConversationResource extends JsonResource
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
            'account_id' => $this->account_id,
            'destination' => $this->destination,
            'destination_id' => $this->destination_id,
            'identity' => $this->whenLoaded('identity', fn (): ?array => $this->identity instanceof ChannelIdentity ? [
                'id' => $this->identity->id,
                'display_name' => $this->identity->display_name,
                'is_member' => $this->identity->isLinked(),
            ] : null),
            'messages' => ChannelMessageResource::collection($this->whenLoaded('messages')),
            'last_inbound_at' => $this->last_inbound_at,
            'last_outbound_at' => $this->last_outbound_at,
            'created_at' => $this->created_at,
        ];
    }
}
