<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Models\Workspaces\Workspace;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * A workspace as super admins see it, with its owner and the tags given.
 *
 * @mixin Workspace
 */
final class CustomerWorkspaceResource extends JsonResource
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
            'slug' => $this->slug,
            'owner' => $this->whenLoaded('owner', fn (): ?array => $this->owner === null ? null : ['id' => $this->owner->id, 'name' => $this->owner->name, 'email' => $this->owner->email]),
            'members_count' => $this->whenCounted('members'),
            'suspended_at' => $this->suspended_at,
            'suspended_reason' => $this->getAttribute('suspended_reason'),
            'tags' => $this->hasAttribute('account_tags') ? $this->getAttribute('account_tags') : [],
            'created_at' => $this->created_at,
        ];
    }
}
