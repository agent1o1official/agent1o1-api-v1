<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Agents;

use App\Actions\Agents\RestoreAgent;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Resources\Agents\AgentResource;
use App\Http\Responses\ApiResponse;
use App\Models\Agents\Agent;
use App\Models\Workspaces\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Bring an agent back from the trash. */
final class AgentRestoreController extends Controller
{
    /** Restore it. */
    public function store(Workspace $workspace, Agent $agent, RestoreAgent $restore): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AgentManage]);
        abort_if($agent->workspace_id !== $workspace->id, 404);

        $restore->handle($agent);

        return ApiResponse::success(['agent' => AgentResource::make($agent)], 'Restored. Its triggers are still off; switch on the ones you want.');
    }
}
