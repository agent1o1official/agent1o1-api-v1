<?php

declare(strict_types=1);

namespace App\Http\Resources\Workspaces;

use App\Http\Resources\Auth\UserResource;
use App\Models\Workspaces\WorkspaceMember;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin WorkspaceMember */
final class MemberResource extends JsonResource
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
            'workspace_id' => $this->workspace_id,
            'user_id' => $this->user_id,
            'role' => $this->role->value,
            'invited_by' => $this->invited_by,
            'joined_at' => $this->joined_at,
            'user' => UserResource::make($this->whenLoaded('user')),
        ];
    }
}
