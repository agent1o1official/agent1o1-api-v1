<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Models\Admin\SuperAdminToken;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * One of a super admin's sessions, marking the one asking.
 *
 * @mixin SuperAdminToken
 */
final class SuperAdminSessionResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    #[Override]
    public function toArray(Request $request): array
    {
        $current = $request->attributes->get('super_admin_token');

        return [
            'id' => $this->id,
            'ip_address' => $this->ip_address,
            'user_agent' => $this->user_agent,
            'last_used_at' => $this->last_used_at,
            'created_at' => $this->created_at,
            'expires_at' => $this->absolute_expires_at,
            'current' => $current instanceof SuperAdminToken && $current->family_id === $this->family_id,
        ];
    }
}
