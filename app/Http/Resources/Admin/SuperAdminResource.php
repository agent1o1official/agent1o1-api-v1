<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Models\Admin\SuperAdmin;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * A super admin account, with what its role allows.
 *
 * @mixin SuperAdmin
 */
final class SuperAdminResource extends JsonResource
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
            'name' => $this->name,
            'email' => $this->email,
            'role' => $this->role->value,
            'role_label' => $this->role->label(),
            'abilities' => $this->role->abilities(),
            'two_factor_enabled' => $this->hasTwoFactorEnabled(),
            'allowed_ips' => $this->allowed_ips ?? [],
            'password_expired' => $this->passwordExpired(),
            'last_login_at' => $this->last_login_at,
            'last_login_ip' => $this->last_login_ip,
            'locked_until' => $this->locked_until,
            'disabled_at' => $this->disabled_at,
            'created_at' => $this->created_at,
        ];
    }
}
