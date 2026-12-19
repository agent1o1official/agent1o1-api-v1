<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Agents;

use App\Actions\Agents\RestoreAgentVersion;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Resources\Agents\AgentResource;
use App\Http\Responses\ApiResponse;
use App\Models\Agents\Agent;
use App\Models\Workspaces\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Put an earlier version back into the agent's draft. */
final class AgentVersionRestoreController extends Controller
{
    /** Restore it into the draft. */
    public function store(Workspace $workspace, Agent $agent, int $version, RestoreAgentVersion $restore): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AgentManage]);
        abort_if($agent->workspace_id !== $workspace->id, 404);

        $restored = $restore->handle($agent, $agent->versions()->where('version', $version)->firstOrFail());

        return ApiResponse::success(['agent' => AgentResource::make($restored->load(['tools', 'currentVersion']))], "Version {$version} is back in the draft.");
    }
}
