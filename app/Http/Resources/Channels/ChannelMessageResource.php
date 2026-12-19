<?php

declare(strict_types=1);

namespace App\Http\Resources\Channels;

use App\Models\Channels\ChannelMessage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * A message in or out of a conversation.
 *
 * @mixin ChannelMessage
 */
final class ChannelMessageResource extends JsonResource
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
            'direction' => $this->direction->value,
            'status' => $this->status->value,
            'text' => $this->text,
            'error' => $this->error,
            'created_at' => $this->created_at,
        ];
    }
}
