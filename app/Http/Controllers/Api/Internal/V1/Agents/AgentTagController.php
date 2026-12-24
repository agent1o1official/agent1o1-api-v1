<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Agents;

use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workflows\SyncWorkflowTagsRequest;
use App\Http\Resources\Agents\AgentResource;
use App\Http\Responses\ApiResponse;
use App\Models\Agents\Agent;
use App\Models\Workspaces\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Set which tags label an agent. */
final class AgentTagController extends Controller
{
    /** Replace its tags. */
    public function update(SyncWorkflowTagsRequest $request, Workspace $workspace, Agent $agent): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AgentManage]);
        abort_if($agent->workspace_id !== $workspace->id, 404);

        $agent->tags()->sync($request->array('tag_ids'));

        return ApiResponse::success(['agent' => AgentResource::make($agent->load(['tags', 'currentVersion']))], 'Agent tags updated.');
    }
}
