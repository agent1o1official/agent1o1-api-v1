<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Runs;

use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Runs\Run;
use App\Models\Workspaces\Workspace;
use App\Services\Runs\RunCostBreakdown;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Show what a run cost. */
final class RunCostController extends Controller
{
    /** Break its credits down. */
    public function __invoke(Workspace $workspace, Run $run, RunCostBreakdown $breakdown): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::RunView]);
        abort_if($run->workspace_id !== $workspace->id, 404);

        return ApiResponse::success($breakdown->for($run));
    }
}
