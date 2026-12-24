<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Agents;

use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Agents\AgentToolRequest;
use App\Http\Resources\Agents\AgentToolResource;
use App\Http\Responses\ApiResponse;
use App\Models\Agents\Agent;
use App\Models\Agents\AgentTool;
use App\Models\Workspaces\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/** The tools on an agent's draft: app steps, Playbooks, knowledge, skills and sub-agents. */
final class AgentToolController extends Controller
{
    /** List them. */
    public function index(Workspace $workspace, Agent $agent): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AgentView]);
        abort_if($agent->workspace_id !== $workspace->id, 404);

        return ApiResponse::success(['tools' => AgentToolResource::collection($agent->tools()->orderBy('kind')->orderBy('ref')->get())]);
    }

    /** Add one. */
    public function store(AgentToolRequest $request, Workspace $workspace, Agent $agent): JsonResponse
    {
        $this->authorizeAgent($workspace, $agent);
        abort_if($agent->tools()->where('kind', $request->string('kind')->toString())->where('ref', $request->string('ref')->toString())->exists(), 422, 'The agent already has that tool.');

        /** @var array<string, mixed> $attributes */
        $attributes = $request->validated();

        return ApiResponse::created(['tool' => AgentToolResource::make($agent->tools()->create($attributes))], 'Tool added.');
    }

    /** Change a tool's fixed settings or the fields the model may set. */
    public function update(AgentToolRequest $request, Workspace $workspace, Agent $agent, AgentTool $tool): JsonResponse
    {
        $this->authorizeAgent($workspace, $agent);
        abort_if($tool->agent_id !== $agent->id, 404);

        /** @var array<string, mixed> $changes */
        $changes = $request->validated();
        $tool->update($changes);

        return ApiResponse::success(['tool' => AgentToolResource::make($tool)], 'Saved.');
    }

    /** Remove a tool. */
    public function destroy(Workspace $workspace, Agent $agent, AgentTool $tool): Response
    {
        $this->authorizeAgent($workspace, $agent);
        abort_if($tool->agent_id !== $agent->id, 404);

        $tool->delete();

        return ApiResponse::noContent();
    }

    /** Check the member manages agents and the agent is the workspace's. */
    private function authorizeAgent(Workspace $workspace, Agent $agent): void
    {
        Gate::authorize('perform', [$workspace, Permission::AgentManage]);
        abort_if($agent->workspace_id !== $workspace->id, 404);
    }
}
