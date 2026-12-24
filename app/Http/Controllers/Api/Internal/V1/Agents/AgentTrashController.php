<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Agents;

use App\Actions\Agents\ForceDeleteAgent;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Agents\Agent;
use App\Models\Workspaces\Workspace;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/** Delete a trashed agent for good, with its conversations, memory, triggers and places on channels. */
final class AgentTrashController extends Controller
{
    /** Delete it. */
    public function destroy(Workspace $workspace, Agent $agent, ForceDeleteAgent $delete): Response
    {
        Gate::authorize('perform', [$workspace, Permission::AgentManage]);
        abort_if($agent->workspace_id !== $workspace->id || ! $agent->trashed(), 404);

        $delete->handle($agent);

        return ApiResponse::noContent();
    }
}
