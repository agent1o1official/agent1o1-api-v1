<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Workflows;

use App\Actions\Workflows\Builder\PromoteBuilderSession;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workflows\PromoteBuilderSessionRequest;
use App\Http\Resources\Workflows\WorkflowResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Workflows\WorkflowBuilderSession;
use App\Models\Workspaces\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Save a builder draft into its workflow. */
final class BuilderPromotionController extends Controller
{
    /** Promote it. */
    public function store(PromoteBuilderSessionRequest $request, Workspace $workspace, WorkflowBuilderSession $session, #[CurrentUser] User $user, PromoteBuilderSession $promote): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::WorkflowBuilderUse]);
        Gate::authorize('perform', [$workspace, Permission::WorkflowManage]);
        abort_if($session->workspace_id !== $workspace->id, 404);

        $workflow = $promote->handle($session, $user, $request->filled('name') ? $request->string('name')->toString() : null, $request->boolean('overwrite'));

        return ApiResponse::success(['workflow' => WorkflowResource::make($workflow->load(['nodes', 'edges']))], 'Draft saved to the workflow.');
    }
}
