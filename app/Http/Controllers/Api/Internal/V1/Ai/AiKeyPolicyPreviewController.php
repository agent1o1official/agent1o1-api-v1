<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Ai;

use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Ai\UpdateAiKeyPolicyRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Ai\WorkspaceAiKeyPolicy;
use App\Models\Workspaces\Workspace;
use App\Services\Ai\Providers\AiKeyPolicyImpact;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Show what a key policy change would do before it is saved. */
final class AiKeyPolicyPreviewController extends Controller
{
    /** Preview the change. */
    public function store(UpdateAiKeyPolicyRequest $request, Workspace $workspace, AiKeyPolicyImpact $impact): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AiCredentialManage]);

        $current = WorkspaceAiKeyPolicy::forWorkspace($workspace->id);
        $settings = $request->settings();

        return ApiResponse::success(['impact' => $impact->preview($workspace, $settings['platform_usage'] ?? $current->platform_usage, $settings['allow_personal_keys'] ?? $current->allow_personal_keys)]);
    }
}
