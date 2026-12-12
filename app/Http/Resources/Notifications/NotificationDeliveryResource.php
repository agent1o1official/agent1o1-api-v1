<?php

declare(strict_types=1);

namespace App\Http\Resources\Notifications;

use App\Models\Notifications\NotificationDelivery;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin NotificationDelivery */
final class NotificationDeliveryResource extends JsonResource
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
            'event_key' => $this->event_key,
            'status' => $this->status->value,
            'attempts' => $this->attempts,
            'error' => $this->error,
            'payload' => $this->payload,
            'delivered_at' => $this->delivered_at,
            'created_at' => $this->created_at,
        ];
    }
}
