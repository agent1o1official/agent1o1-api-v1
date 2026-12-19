<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Agents;

use App\Actions\Agents\PublishAgentVersion;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Resources\Agents\AgentVersionResource;
use App\Http\Responses\ApiResponse;
use App\Models\Agents\Agent;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use App\Services\Agents\AccountWarnings;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** An agent's published versions: list them, read one by its number, and publish the draft as the next. */
final class AgentVersionController extends Controller
{
    /** List them, newest first. */
    public function index(Workspace $workspace, Agent $agent): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AgentView]);
        abort_if($agent->workspace_id !== $workspace->id, 404);

        return ApiResponse::success(['versions' => AgentVersionResource::collection($agent->versions()->latest('version')->get())]);
    }

    /** Read one, with its snapshot. */
    public function show(Workspace $workspace, Agent $agent, int $version): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AgentView]);
        abort_if($agent->workspace_id !== $workspace->id, 404);

        return ApiResponse::success(['version' => AgentVersionResource::make($agent->versions()->where('version', $version)->firstOrFail())]);
    }

    /** Publish the draft. */
    public function store(Request $request, Workspace $workspace, Agent $agent, #[CurrentUser] User $user, PublishAgentVersion $publish, AccountWarnings $warnings): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AgentManage]);
        abort_if($agent->workspace_id !== $workspace->id, 404);
        $request->validate(['note' => ['nullable', 'string', 'max:255']]);

        $version = $publish->handle($agent, $user, $request->filled('note') ? $request->string('note')->toString() : null);

        return ApiResponse::created(['version' => AgentVersionResource::make($version), 'warnings' => $warnings->for($agent)], "Published version {$version->version}.");
    }
}
