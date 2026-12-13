<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Agents;

use App\Actions\Agents\DuplicateAgent;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Resources\Agents\AgentResource;
use App\Http\Responses\ApiResponse;
use App\Models\Agents\Agent;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Copy an agent into a new, unpublished one. */
final class AgentDuplicateController extends Controller
{
    /** Copy it. */
    public function store(Workspace $workspace, Agent $agent, #[CurrentUser] User $user, DuplicateAgent $duplicate): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AgentManage]);
        abort_if($agent->workspace_id !== $workspace->id, 404);

        return ApiResponse::created(['agent' => AgentResource::make($duplicate->handle($agent, $user)->load('tools'))], 'Agent copied.');
    }
}
