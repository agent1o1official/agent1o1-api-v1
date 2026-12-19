<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Workflows;

use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workflows\BuilderAssistRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Workflows\WorkflowBuilderSession;
use App\Models\Workspaces\Workspace;
use App\Services\Workflows\Builder\BuilderAssistant;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Review a builder draft and suggest improvements. */
final class BuilderImprovementController extends Controller
{
    /** Suggest them. */
    public function __invoke(BuilderAssistRequest $request, Workspace $workspace, WorkflowBuilderSession $session, #[CurrentUser] User $user, BuilderAssistant $assistant): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::WorkflowBuilderUse]);
        abort_if($session->workspace_id !== $workspace->id, 404);

        if ($session->currentGraph()['nodes'] === []) {
            return ApiResponse::error('The draft has no nodes to review yet.', 422, ['draft' => ['The draft has no nodes to review yet.']]);
        }

        return ApiResponse::success(['improvements' => $assistant->suggestImprovements($session, $user, $request->pickedModel())]);
    }
}
