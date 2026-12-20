<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Ai;

use App\Actions\Workspaces\RecordAuditEvent;
use App\Enums\Workspaces\AuditAction;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Ai\UpdateModelSettingsRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Ai\WorkspaceModelSettings;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Show and change which models a workspace offers, and its default. */
final class WorkspaceModelSettingsController extends Controller
{
    /** Show the settings. */
    public function show(Workspace $workspace, #[CurrentUser] User $user): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AgentView]);

        return ApiResponse::success(['settings' => $this->present($workspace, $user, WorkspaceModelSettings::forWorkspace($workspace->id))]);
    }

    /** Change the settings. */
    public function update(UpdateModelSettingsRequest $request, Workspace $workspace, #[CurrentUser] User $user, RecordAuditEvent $recordAuditEvent): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::WorkspaceUpdate]);

        $settings = WorkspaceModelSettings::query()->updateOrCreate(['workspace_id' => $workspace->id], $request->settings());

        $recordAuditEvent->handle($workspace, AuditAction::ModelSettingsUpdated, null, ['default_model_catalog_id' => $settings->default_model_catalog_id, 'allowed_model_catalog_ids' => $settings->allowed_model_catalog_ids]);

        return ApiResponse::success(['settings' => $this->present($workspace, $user, $settings)], 'Model settings updated.');
    }

    /**
     * Show the settings as the API returns them.
     *
     * @return array<string, mixed>
     */
    private function present(Workspace $workspace, User $user, WorkspaceModelSettings $settings): array
    {
        return [
            'default_model_catalog_id' => $settings->default_model_catalog_id,
            'allowed_model_catalog_ids' => $settings->allowed_model_catalog_ids,
            'can_manage' => $workspace->allows($user, Permission::WorkspaceUpdate),
        ];
    }
}
