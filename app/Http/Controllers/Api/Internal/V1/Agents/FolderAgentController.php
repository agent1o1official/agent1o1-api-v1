<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Agents;

use App\Enums\Workflows\FolderType;
use App\Enums\Workspaces\Permission;
use App\Http\Responses\ApiResponse;
use App\Models\Agents\Agent;
use App\Models\Workspaces\Workspace;
use App\Rules\Workflows\WorkspaceFolder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Move agents into a folder, or out of every folder. */
final class FolderAgentController
{
    /** Move them. */
    public function store(Request $request, Workspace $workspace): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AgentManage]);
        $request->validate(['agent_ids' => ['required', 'array', 'min:1', 'max:500'], 'agent_ids.*' => ['uuid'], 'folder_id' => ['nullable', 'uuid', WorkspaceFolder::of($workspace, FolderType::Agent)]]);

        Agent::query()->where('workspace_id', $workspace->id)->whereIn('id', $request->array('agent_ids'))->update(['folder_id' => $request->input('folder_id')]);

        return ApiResponse::success(message: 'Agents moved.');
    }
}
