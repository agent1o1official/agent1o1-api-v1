<?php

declare(strict_types=1);

namespace App\Http\Resources\Auth;

use App\Models\Auth\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin User */
final class UserResource extends JsonResource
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
            'name' => $this->name,
            'email' => $this->email,
            'timezone' => $this->timezone,
            'email_verified_at' => $this->email_verified_at,
            'pending_email' => $this->pending_email,
            'two_factor_enabled' => $this->hasTwoFactorEnabled(),
            'has_password' => $this->has_password,
            'current_workspace_id' => $this->current_workspace_id,
            'avatar_url' => $this->avatarUrl(),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
