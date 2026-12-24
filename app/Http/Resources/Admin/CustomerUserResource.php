<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * A user as super admins see them, with their workspaces when loaded and the tags given.
 *
 * @mixin User
 */
final class CustomerUserResource extends JsonResource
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
            'email_verified_at' => $this->email_verified_at,
            'suspended_at' => $this->suspended_at,
            'suspended_reason' => $this->getAttribute('suspended_reason'),
            'workspaces_count' => $this->whenCounted('workspaces'),
            'workspaces' => $this->whenLoaded('workspaces', fn (): array => $this->workspaces->map(fn (Workspace $workspace): array => ['id' => $workspace->id, 'name' => $workspace->name, 'slug' => $workspace->slug, 'suspended_at' => $workspace->suspended_at])->all()),
            'tags' => $this->hasAttribute('account_tags') ? $this->getAttribute('account_tags') : [],
            'created_at' => $this->created_at,
        ];
    }
}
