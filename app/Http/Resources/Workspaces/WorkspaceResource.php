<?php

declare(strict_types=1);

namespace App\Http\Resources\Workspaces;

use App\Enums\Workspaces\Permission;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Show a workspace with the caller's role and what it lets them do.
 *
 * @mixin Workspace
 */
final class WorkspaceResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $user = $request->user();
        $role = $user instanceof User ? $this->roleOf($user) : null;

        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'avatar' => $this->avatar,
            'timezone' => $this->timezone,
            'owner_id' => $this->owner_id,
            'role' => $role?->value,
            'permissions' => array_map(fn (Permission $permission): string => $permission->value, $role?->permissions() ?? []),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
