<?php

declare(strict_types=1);

namespace App\Http\Resources\Notifications;

use App\Models\Notifications\InboxNotification;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin InboxNotification */
final class NotificationResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $data = is_array($this->data['data'] ?? null) ? $this->data['data'] : [];
        $event = $this->event();
        $path = $event?->actionPath($this->workspace_id, $data);

        return [
            'id' => $this->id,
            'type' => $this->event_key,
            'category' => $this->category->value,
            'severity' => $this->severity->value,
            'title' => $this->data['title'] ?? null,
            'body' => $this->data['body'] ?? null,
            'data' => $data,
            'workspace_id' => $this->workspace_id,
            'action' => $path === null ? null : ['label' => $event->actionLabel($data), 'url' => $path],
            'needs_action' => $event?->definition()->needsAction ?? false,
            'group_count' => $this->group_count,
            'read_at' => $this->read_at,
            'archived_at' => $this->archived_at,
            'occurred_at' => $this->occurred_at,
            'created_at' => $this->created_at,
        ];
    }
}
