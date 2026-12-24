<?php

declare(strict_types=1);

namespace App\Http\Resources\Channels;

use App\Models\Channels\Device;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * A member's device, without its push token.
 *
 * @mixin Device
 */
final class DeviceResource extends JsonResource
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
            'platform' => $this->platform->value,
            'name' => $this->name,
            'has_push' => $this->push_token !== null,
            'push_enabled' => $this->push_enabled,
            'app_version' => $this->app_version,
            'channel' => "private-device.{$this->id}",
            'last_seen_at' => $this->last_seen_at,
            'created_at' => $this->created_at,
        ];
    }
}
