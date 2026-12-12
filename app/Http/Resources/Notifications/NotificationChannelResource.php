<?php

declare(strict_types=1);

namespace App\Http\Resources\Notifications;

use App\Models\Notifications\NotificationChannel;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Show a channel; only its URL's host is shown, since the full URL can be a secret.
 *
 * @mixin NotificationChannel
 */
final class NotificationChannelResource extends JsonResource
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
            'type' => $this->type->value,
            'name' => $this->name,
            'host' => parse_url($this->config['url'], PHP_URL_HOST),
            'is_active' => $this->is_active,
            'consecutive_failures' => $this->consecutive_failures,
            'last_delivered_at' => $this->last_delivered_at,
            'last_failed_at' => $this->last_failed_at,
            'last_error' => $this->last_error,
            'disabled_at' => $this->disabled_at,
            'created_at' => $this->created_at,
        ];
    }
}
