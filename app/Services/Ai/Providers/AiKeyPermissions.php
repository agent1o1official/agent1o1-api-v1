<?php

declare(strict_types=1);

namespace App\Services\Ai\Providers;

use App\Enums\Integrations\ConnectorCredentialScope;
use App\Enums\Workspaces\Permission;
use App\Models\Ai\AiProviderCredential;
use App\Models\Ai\WorkspaceAiKeyPolicy;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;

/** Decide who may add which AI provider keys: team keys need key management, personal keys need the policy to allow them. */
final class AiKeyPermissions
{
    /** Determine whether a member may add or manage keys of a scope. */
    public function mayManage(Workspace $workspace, User $user, ConnectorCredentialScope $scope): bool
    {
        $role = $workspace->roleOf($user);

        return match ($scope) {
            ConnectorCredentialScope::Team => $role?->has(Permission::AiCredentialManage) ?? false,
            ConnectorCredentialScope::Personal => ($role?->has(Permission::AiCredentialUsePersonal) ?? false) && WorkspaceAiKeyPolicy::forWorkspace($workspace->id)->allow_personal_keys,
        };
    }

    /**
     * Refuse unless the user can see the key and manage keys of its scope; someone else's personal key is not found.
     *
     * @throws AuthorizationException
     */
    public function authorizeManage(Workspace $workspace, AiProviderCredential $credential, User $user): void
    {
        Gate::authorize('perform', [$workspace, Permission::AiCredentialView]);
        abort_unless($credential->isVisibleTo($workspace, $user), 404);
        abort_unless($this->mayManage($workspace, $user, $credential->scope), 403, "You can't manage this key.");
    }

    /** Get the scope a one-click connection is saved under: the team's when allowed, else personal, else none. */
    public function connectScope(Workspace $workspace, User $user): ?ConnectorCredentialScope
    {
        foreach ([ConnectorCredentialScope::Team, ConnectorCredentialScope::Personal] as $scope) {
            if ($this->mayManage($workspace, $user, $scope)) {
                return $scope;
            }
        }

        return null;
    }
}
