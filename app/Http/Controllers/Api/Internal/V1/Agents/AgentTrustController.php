<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Agents;

use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Agents\Agent;
use App\Models\Workspaces\Workspace;
use App\Services\Agents\Trust\AgentTrust;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** List the tools an agent runs without asking and the ones it has earned trust on, trust one, or make one ask again. */
final class AgentTrustController extends Controller
{
    public function __construct(private readonly AgentTrust $trust) {}

    /** List them. */
    public function index(Workspace $workspace, Agent $agent): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AgentView]);
        abort_if($agent->workspace_id !== $workspace->id, 404);

        return ApiResponse::success($this->state($agent));
    }

    /** Let a tool run without asking. */
    public function store(Request $request, Workspace $workspace, Agent $agent): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AgentPolicyManage]);
        abort_if($agent->workspace_id !== $workspace->id, 404);
        $request->validate(['tool' => ['required', 'string', 'max:255']]);
        abort_unless($this->trust->trust($agent, $request->string('tool')->toString()), 422, 'The agent has no app step or Playbook by that name.');

        return ApiResponse::success($this->state($agent), 'The tool now runs without asking.');
    }

    /** Make a tool ask again. */
    public function destroy(Workspace $workspace, Agent $agent, string $tool): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AgentPolicyManage]);
        abort_if($agent->workspace_id !== $workspace->id, 404);
        $this->trust->revoke($agent, $tool);

        return ApiResponse::success($this->state($agent), 'The tool asks again.');
    }

    /**
     * Get what the agent is trusted with and could be.
     *
     * @return array{trusted: list<string>, suggestions: list<array{tool: string, approvals: int}>}
     */
    private function state(Agent $agent): array
    {
        return ['trusted' => $this->trust->trusted($agent), 'suggestions' => $this->trust->suggestions($agent)];
    }
}
