<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Agents;

use App\Enums\Agents\ReflectionStatus;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Resources\Agents\AgentReflectionResource;
use App\Http\Responses\ApiResponse;
use App\Models\Agents\AgentReflection;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Dismiss a proposed improvement. */
final class AgentReflectionDismissController extends Controller
{
    /** Decide it. */
    public function store(Workspace $workspace, AgentReflection $reflection, #[CurrentUser] User $user): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AgentManage]);
        abort_if($reflection->workspace_id !== $workspace->id, 404);

        abort_if($reflection->status !== ReflectionStatus::Pending, 422, 'This reflection was already decided.');
        $reflection->update(['status' => ReflectionStatus::Dismissed, 'decided_by' => $user->id, 'decided_at' => now()]);
        $applied = $reflection;

        return ApiResponse::success(['reflection' => AgentReflectionResource::make($applied)], 'Dismissed.');
    }
}
