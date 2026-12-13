<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Workflows;

use App\Actions\Workflows\DuplicateWorkflow;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Resources\Workflows\WorkflowResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Workflows\Workflow;
use App\Models\Workspaces\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Copy a workflow into a new draft. */
final class WorkflowDuplicateController extends Controller
{
    /** Duplicate it. */
    public function store(Workspace $workspace, Workflow $workflow, #[CurrentUser] User $user, DuplicateWorkflow $duplicate): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::WorkflowManage]);
        abort_if($workflow->workspace_id !== $workspace->id, 404);

        return ApiResponse::created(['workflow' => WorkflowResource::make($duplicate->handle($workflow, $user)->load(['nodes', 'edges']))], 'Workflow duplicated successfully.');
    }
}
