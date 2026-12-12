<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Runs;

use App\Enums\Runs\NodeRunStatus;
use App\Enums\Runs\RunStatus;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Runs\IndexRunsRequest;
use App\Http\Resources\Runs\RunResource;
use App\Http\Responses\ApiResponse;
use App\Models\Runs\Run;
use App\Models\Workspaces\Workspace;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** List and show a workspace's runs. */
final class RunController extends Controller
{
    /** List the runs, newest first; "awaiting approval" includes runs with a step waiting for one. */
    public function index(IndexRunsRequest $request, Workspace $workspace): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::RunView]);

        $status = $request->string('status')->toString();

        $runs = Run::query()
            ->where('workspace_id', $workspace->id)
            ->when($status !== '', fn (Builder $query): Builder => $status === RunStatus::AwaitingApproval->value
                ? $query->where(fn (Builder $query): Builder => $query->where('status', RunStatus::AwaitingApproval)->orWhere(fn (Builder $query): Builder => $query->where('status', RunStatus::Running)->whereHas('nodeRuns', fn (Builder $nodeRuns): Builder => $nodeRuns->where('status', NodeRunStatus::AwaitingApproval))))
                : $query->where('status', $status))
            ->when($request->string('workflow_id')->toString(), fn (Builder $query, string $workflowId): Builder => $query->where('workflow_id', $workflowId))
            ->when($request->string('runnable_type')->toString(), fn (Builder $query, string $type): Builder => $query->where('runnable_type', $type))
            ->when($request->string('trigger_type')->toString(), fn (Builder $query, string $type): Builder => $query->where('trigger_type', $type))
            ->when($request->string('exclude_trigger_type')->toString(), fn (Builder $query, string $type): Builder => $query->where('trigger_type', '!=', $type))
            ->with('nodeRuns.creditTransaction')
            ->latest()
            ->paginate($request->integer('per_page', 25))
            ->withQueryString();

        return ApiResponse::paginated(RunResource::collection($runs));
    }

    /** Show a run with its steps. */
    public function show(Workspace $workspace, Run $run): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::RunView]);
        abort_if($run->workspace_id !== $workspace->id, 404);

        return ApiResponse::success(['run' => RunResource::make($run->load('nodeRuns.creditTransaction'))]);
    }
}
