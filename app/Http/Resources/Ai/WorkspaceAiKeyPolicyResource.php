<?php

declare(strict_types=1);

namespace App\Http\Resources\Ai;

use App\Enums\Workspaces\Permission;
use App\Models\Ai\WorkspaceAiKeyPolicy;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin WorkspaceAiKeyPolicy */
final class WorkspaceAiKeyPolicyResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $user = $request->user();

        return [
            'platform_usage' => $this->platform_usage->value,
            'allow_personal_keys' => $this->allow_personal_keys,
            'team_keys_cover_personal_assistants' => $this->team_keys_cover_personal_assistants,
            'can_manage' => $user instanceof User && (Workspace::query()->find($this->workspace_id)?->roleOf($user)?->has(Permission::AiCredentialManage) ?? false),
            'updated_at' => $this->updated_at,
        ];
    }
}
