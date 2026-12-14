<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Agents;

use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Resources\Agents\AgentReflectionResource;
use App\Http\Responses\ApiResponse;
use App\Jobs\Agents\ReviewAgentJob;
use App\Models\Agents\Agent;
use App\Models\Agents\AgentReflection;
use App\Models\Agents\AgentReflectionRun;
use App\Models\Workspaces\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** An agent's reviews: list them, and start one now. */
final class AgentReflectionRunController extends Controller
{
    private const int LIMIT = 50;

    /** List them, newest first. */
    public function index(Workspace $workspace, Agent $agent): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AgentView]);
        abort_if($agent->workspace_id !== $workspace->id, 404);

        $runs = AgentReflectionRun::query()->where('agent_id', $agent->id)->latest()->limit(self::LIMIT)->get()
            ->map(fn (AgentReflectionRun $run): array => [
                'id' => $run->id,
                'status' => $run->status->value,
                'conversations_count' => $run->conversations_count,
                'reflections_count' => $run->reflections_count,
                'skip_reason' => $run->skip_reason,
                'error' => $run->error,
                'started_at' => $run->started_at,
                'finished_at' => $run->finished_at,
            ]);

        return ApiResponse::success(['runs' => $runs]);
    }

    /** Show one review with the suggestions it made. */
    public function show(Workspace $workspace, AgentReflectionRun $run): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AgentView]);
        abort_if($run->workspace_id !== $workspace->id, 404);

        return ApiResponse::success([
            'run' => [
                'id' => $run->id,
                'agent_id' => $run->agent_id,
                'status' => $run->status->value,
                'conversations_count' => $run->conversations_count,
                'reflections_count' => $run->reflections_count,
                'skip_reason' => $run->skip_reason,
                'error' => $run->error,
                'started_at' => $run->started_at,
                'finished_at' => $run->finished_at,
            ],
            'reflections' => AgentReflectionResource::collection(AgentReflection::query()->where('run_id', $run->id)->orderByDesc('confidence')->get()),
        ]);
    }

    /** Start a review now. */
    public function store(Workspace $workspace, Agent $agent): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AgentManage]);
        abort_if($agent->workspace_id !== $workspace->id, 404);

        dispatch(new ReviewAgentJob($agent->id));

        return ApiResponse::success(null, 'Review started.', 202);
    }
}
