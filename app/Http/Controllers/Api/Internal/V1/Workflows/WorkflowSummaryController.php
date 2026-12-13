<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Workflows;

use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Workflows\Workflow;
use App\Models\Workspaces\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Count the workflows for the page's stat cards. */
final class WorkflowSummaryController extends Controller
{
    /** Show the totals. */
    public function show(Workspace $workspace, #[CurrentUser] User $user): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::WorkflowView]);

        $visible = fn (): Builder => Workflow::query()->where('workspace_id', $workspace->id)->visible();

        return ApiResponse::success([
            'total' => $visible()->count(),
            'published' => $visible()->whereNotNull('current_version_id')->count(),
            'favorites' => $visible()->whereHas('favoritedByUsers', fn (Builder $users): Builder => $users->where('users.id', $user->id))->count(),
        ]);
    }
}
