<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Runs;

use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Resources\Runs\NodeRunDetailResource;
use App\Http\Responses\ApiResponse;
use App\Models\Runs\NodeRun;
use App\Models\Runs\Run;
use App\Models\Workspaces\Workspace;
use App\Services\Runs\RunOwners;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** List and show a run's steps in full. */
final class NodeRunController extends Controller
{
    /** List the steps in the order they ran. */
    public function index(Workspace $workspace, Run $run): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::RunView]);
        abort_if($run->workspace_id !== $workspace->id, 404);

        return ApiResponse::success(['node_runs' => NodeRunDetailResource::collection($run->nodeRuns()->with('creditTransaction')->oldest('created_at')->oldest('id')->get())]);
    }

    /** Show a step, with the runs it started, named after what ran. */
    public function show(Workspace $workspace, Run $run, NodeRun $nodeRun, RunOwners $owners): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::RunView]);
        abort_if($run->workspace_id !== $workspace->id || $nodeRun->run_id !== $run->id, 404);

        $owners->name($nodeRun->load(['childRuns', 'creditTransaction'])->childRuns);

        return ApiResponse::success(['node_run' => NodeRunDetailResource::make($nodeRun)]);
    }
}
