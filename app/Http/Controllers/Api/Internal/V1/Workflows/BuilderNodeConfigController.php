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
use InvalidArgumentException;

/** Propose a config for one step of a builder draft, without applying it. */
final class BuilderNodeConfigController extends Controller
{
    /** Propose it. */
    public function __invoke(BuilderAssistRequest $request, Workspace $workspace, WorkflowBuilderSession $session, #[CurrentUser] User $user, BuilderAssistant $assistant): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::WorkflowBuilderUse]);
        abort_if($session->workspace_id !== $workspace->id, 404);

        $request->validate(['instruction' => ['required'], 'type' => ['required_without:key'], 'key' => ['required_without:type']]);

        try {
            $proposal = $assistant->configureNode($session, $user, $request->string('instruction')->toString(), $request->text('type'), $request->text('key'), $request->pickedModel());
        } catch (InvalidArgumentException $exception) {
            return ApiResponse::error($exception->getMessage(), 422, ['node' => [$exception->getMessage()]]);
        }

        return ApiResponse::success(['proposal' => $proposal]);
    }
}
