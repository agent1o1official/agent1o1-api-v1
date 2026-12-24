<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Agents;

use App\Actions\Agents\ApplyReflection;
use App\Enums\Workspaces\Permission;
use App\Exceptions\Agents\ReflectionNotApplicable;
use App\Http\Controllers\Controller;
use App\Http\Resources\Agents\AgentReflectionResource;
use App\Http\Responses\ApiResponse;
use App\Models\Agents\AgentReflection;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Apply a proposed improvement to the agent's draft. */
final class AgentReflectionApplyController extends Controller
{
    /**
     * Decide it.
     *
     * @throws ReflectionNotApplicable
     */
    public function store(Workspace $workspace, AgentReflection $reflection, #[CurrentUser] User $user, ApplyReflection $apply): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AgentManage]);
        abort_if($reflection->workspace_id !== $workspace->id, 404);

        $applied = $apply->handle($reflection, $user);

        return ApiResponse::success(['reflection' => AgentReflectionResource::make($applied)], 'Applied to the draft.');
    }
}
