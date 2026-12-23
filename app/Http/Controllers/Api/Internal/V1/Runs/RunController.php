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
use App\Services\Runs\RunOwners;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/** List and show a workspace's runs. */
final class RunController extends Controller
{
    public function __construct(private readonly RunOwners $owners) {}

    /**
     * List the runs, newest first, also by the agent they worked for; "awaiting approval" includes runs with a step waiting for one.
     *
     * A search finds runs by the name of their workflow or agent, or by their own id.
     */
    public function index(IndexRunsRequest $request, Workspace $workspace): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::RunView]);

        $status = $request->string('status')->toString();
        $search = trim($request->string('search')->toString());

        $runs = Run::query()
            ->where('workspace_id', $workspace->id)
            ->when($status !== '', fn (Builder $query): Builder => $status === RunStatus::AwaitingApproval->value
                ? $query->where(fn (Builder $query): Builder => $query->where('status', RunStatus::AwaitingApproval)->orWhere(fn (Builder $query): Builder => $query->where('status', RunStatus::Running)->whereHas('nodeRuns', fn (Builder $nodeRuns): Builder => $nodeRuns->where('status', NodeRunStatus::AwaitingApproval))))
                : $query->where('status', $status))
            ->when($request->string('workflow_id')->toString(), fn (Builder $query, string $workflowId): Builder => $query->where('workflow_id', $workflowId))
            ->when($request->string('agent_id')->toString(), fn (Builder $query, string $agentId): Builder => $query->where('agent_context->agent_id', $agentId))
            ->when($request->string('runnable_type')->toString(), fn (Builder $query, string $type): Builder => $query->where('runnable_type', $type))
            ->when($request->string('trigger_type')->toString(), fn (Builder $query, string $type): Builder => $query->where('trigger_type', $type))
            ->when($request->string('exclude_trigger_type')->toString(), fn (Builder $query, string $type): Builder => $query->where('trigger_type', '!=', $type))
            ->when($search !== '', fn (Builder $query): Builder => $this->search($query, $workspace, $search))
            ->with('nodeRuns.creditTransaction')
            ->latest()
            ->paginate($request->integer('per_page', 25))
            ->withQueryString();
        $this->owners->name($runs->items());

        return ApiResponse::paginated(RunResource::collection($runs));
    }

    /** Show a run with its steps. */
    public function show(Workspace $workspace, Run $run): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::RunView]);
        abort_if($run->workspace_id !== $workspace->id, 404);

        $this->owners->name([$run->load('nodeRuns.creditTransaction')]);

        return ApiResponse::success(['run' => RunResource::make($run)]);
    }

    /**
     * Keep the runs whose workflow, agent or own id matches the search.
     *
     * @param  Builder<Run>  $query
     *
     * @return Builder<Run>
     */
    private function search(Builder $query, Workspace $workspace, string $search): Builder
    {
        $owners = $this->owners->named($workspace->id, $search);

        return $query->where(fn (Builder $match): Builder => $match
            ->whereIn('workflow_id', $owners['workflow_ids'])
            ->orWhereIn('agent_context->agent_id', $owners['agent_ids'])
            ->when(Str::isUuid($search), fn (Builder $match): Builder => $match->orWhere('id', $search)));
    }
}
