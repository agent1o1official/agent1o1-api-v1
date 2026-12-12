<?php

declare(strict_types=1);

namespace App\Http\Resources\Notifications;

use App\Models\Notifications\NotificationRoute;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin NotificationRoute */
final class NotificationRouteResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'notification_channel_id' => $this->notification_channel_id,
            'event_key' => $this->event_key?->value,
            'category' => $this->category?->value,
            'min_severity' => $this->min_severity?->value,
            'created_at' => $this->created_at,
        ];
    }
}
