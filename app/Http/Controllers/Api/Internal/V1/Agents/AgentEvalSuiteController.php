<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Agents;

use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Agents\EvalSuiteRequest;
use App\Http\Resources\Agents\EvalSuiteResource;
use App\Http\Responses\ApiResponse;
use App\Models\Agents\Agent;
use App\Models\Agents\AgentEvalSuite;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/** An agent's eval suites. */
final class AgentEvalSuiteController extends Controller
{
    /** List them. */
    public function index(Workspace $workspace, Agent $agent): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AgentView]);
        abort_if($agent->workspace_id !== $workspace->id, 404);

        return ApiResponse::success(['suites' => EvalSuiteResource::collection(AgentEvalSuite::query()->where('agent_id', $agent->id)->latest()->get())]);
    }

    /** Make one. */
    public function store(EvalSuiteRequest $request, Workspace $workspace, Agent $agent, #[CurrentUser] User $user): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AgentManage]);
        abort_if($agent->workspace_id !== $workspace->id, 404);

        /** @var array<string, mixed> $attributes */
        $attributes = $request->validated();
        $suite = AgentEvalSuite::query()->create([...$attributes, 'workspace_id' => $workspace->id, 'agent_id' => $agent->id, 'created_by' => $user->id]);

        return ApiResponse::created(['suite' => EvalSuiteResource::make($suite->load('cases'))], 'Suite created.');
    }

    /** Read one with its cases. */
    public function show(Workspace $workspace, AgentEvalSuite $suite): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AgentView]);
        abort_if($suite->workspace_id !== $workspace->id, 404);

        return ApiResponse::success(['suite' => EvalSuiteResource::make($suite->load('cases'))]);
    }

    /** Change one. */
    public function update(EvalSuiteRequest $request, Workspace $workspace, AgentEvalSuite $suite): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AgentManage]);
        abort_if($suite->workspace_id !== $workspace->id, 404);

        /** @var array<string, mixed> $changes */
        $changes = $request->validated();
        $suite->update($changes);

        return ApiResponse::success(['suite' => EvalSuiteResource::make($suite->load('cases'))], 'Saved.');
    }

    /** Delete one with its cases and runs. */
    public function destroy(Workspace $workspace, AgentEvalSuite $suite): Response
    {
        Gate::authorize('perform', [$workspace, Permission::AgentManage]);
        abort_if($suite->workspace_id !== $workspace->id, 404);

        $suite->delete();

        return ApiResponse::noContent();
    }
}
