<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Orb;

use App\Enums\Orb\StyleKind;
use App\Enums\Orb\StyleSource;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Orb\StyleRevision;
use App\Models\Workspaces\Workspace;
use App\Services\Orb\Style\StyleProfiles;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Bring back an earlier version of a style, as a new version. */
final class StyleRestoreController extends Controller
{
    /** Bring it back. */
    public function store(Workspace $workspace, string $kind, StyleRevision $revision, #[CurrentUser] User $user, StyleProfiles $profiles): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AssistantUse]);
        abort_if($revision->getAttribute('workspace_id') !== $workspace->id || $revision->getAttribute('user_id') !== $user->id || $revision->kind !== StyleKind::from($kind), 404);
        $restored = $profiles->update($workspace->id, $user->id, $revision->kind, $revision->notes, StyleSource::Restore, "Back to version {$revision->version}");

        return ApiResponse::success(['style' => ['kind' => $kind, 'notes' => $restored->notes, 'version' => $restored->version]], 'Restored.');
    }
}
