<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Workflows;

use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use App\Services\Workflows\Builder\BuilderModels;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Say whether any model can answer the member in the builder, so the editor can offer it or ask for a key. */
final class BuilderModelAvailabilityController extends Controller
{
    /** Show it. */
    public function show(Workspace $workspace, #[CurrentUser] User $user, BuilderModels $models): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::WorkflowBuilderUse]);

        return ApiResponse::success(['is_available' => $models->isAvailableFor($workspace->id, $user->id)]);
    }
}
