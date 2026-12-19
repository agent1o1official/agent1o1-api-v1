<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Models\Admin\SuperAdminAuditLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * One audit log entry, with who made the change when loaded.
 *
 * @mixin SuperAdminAuditLog
 */
final class AuditLogResource extends JsonResource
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
            'sequence' => $this->sequence,
            'hash' => $this->hash,
            'action' => $this->action,
            'actor' => $this->whenLoaded('admin', fn (): ?array => $this->admin === null ? null : ['id' => $this->admin->id, 'name' => $this->admin->name, 'email' => $this->admin->email]),
            'actor_label' => $this->actor_label,
            'subject_type' => $this->subject_type,
            'subject_id' => $this->subject_id,
            'before' => $this->before,
            'after' => $this->after,
            'reason' => $this->reason,
            'ip_address' => $this->ip_address,
            'request_id' => $this->request_id,
            'created_at' => $this->created_at,
        ];
    }
}
