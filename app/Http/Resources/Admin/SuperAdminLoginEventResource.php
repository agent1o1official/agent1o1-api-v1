<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Models\Admin\SuperAdminLoginEvent;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * One entry in a super admin's sign-in history.
 *
 * @mixin SuperAdminLoginEvent
 */
final class SuperAdminLoginEventResource extends JsonResource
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
            'event' => $this->event,
            'context' => $this->context,
            'ip_address' => $this->ip_address,
            'user_agent' => $this->user_agent,
            'created_at' => $this->created_at,
        ];
    }
}
