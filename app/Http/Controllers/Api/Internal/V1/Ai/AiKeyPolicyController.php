<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Ai;

use App\Actions\Workspaces\RecordAuditEvent;
use App\Enums\Workspaces\AuditAction;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Ai\UpdateAiKeyPolicyRequest;
use App\Http\Resources\Ai\WorkspaceAiKeyPolicyResource;
use App\Http\Responses\ApiResponse;
use App\Models\Ai\WorkspaceAiKeyPolicy;
use App\Models\Workspaces\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Show and change how a workspace's AI calls use keys. */
final class AiKeyPolicyController extends Controller
{
    /** Show the policy, or the defaults. */
    public function show(Workspace $workspace): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AiCredentialView]);

        return ApiResponse::success(['policy' => WorkspaceAiKeyPolicyResource::make(WorkspaceAiKeyPolicy::forWorkspace($workspace->id))]);
    }

    /** Change it. */
    public function update(UpdateAiKeyPolicyRequest $request, Workspace $workspace, RecordAuditEvent $recordAuditEvent): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AiCredentialManage]);

        $policy = WorkspaceAiKeyPolicy::query()->updateOrCreate(['workspace_id' => $workspace->id], $request->settings());

        $recordAuditEvent->handle($workspace, AuditAction::AiKeyPolicyUpdated, null, ['platform_usage' => $policy->platform_usage->value, 'allow_personal_keys' => $policy->allow_personal_keys]);

        return ApiResponse::success(['policy' => WorkspaceAiKeyPolicyResource::make($policy)], 'AI key policy updated.');
    }
}
