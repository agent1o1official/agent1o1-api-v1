<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Agents;

use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Agents\AgentInstructionsRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Agents\Agent;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use App\Services\Agents\AgentInstructionWriter;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Suggest better instructions for an agent; nothing is saved until the member saves the draft. */
final class AgentInstructionController extends Controller
{
    /** Suggest them. */
    public function store(AgentInstructionsRequest $request, Workspace $workspace, Agent $agent, #[CurrentUser] User $user, AgentInstructionWriter $writer): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AgentManage]);
        abort_if($agent->workspace_id !== $workspace->id, 404);

        return ApiResponse::success($writer->suggest($agent, $user, $request->text('current'), $request->text('change'), $request->pickedModel()));
    }
}
