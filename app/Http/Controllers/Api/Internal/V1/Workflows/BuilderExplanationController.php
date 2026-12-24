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

/** Explain a builder draft in plain language. */
final class BuilderExplanationController extends Controller
{
    /** Explain it. */
    public function __invoke(BuilderAssistRequest $request, Workspace $workspace, WorkflowBuilderSession $session, #[CurrentUser] User $user, BuilderAssistant $assistant): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::WorkflowBuilderUse]);
        abort_if($session->workspace_id !== $workspace->id, 404);

        if ($session->currentGraph()['nodes'] === []) {
            return ApiResponse::error('The draft has no nodes to explain yet.', 422, ['draft' => ['The draft has no nodes to explain yet.']]);
        }

        return ApiResponse::success(['explanation' => $assistant->explain($session, $user, $request->pickedModel())]);
    }
}
