<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Agents;

use App\Actions\Workspaces\RecordAuditEvent;
use App\Enums\Workspaces\AuditAction;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Agents\AgentPolicyRequest;
use App\Http\Resources\Agents\AgentPolicyResource;
use App\Http\Responses\ApiResponse;
use App\Models\Agents\AgentPolicy;
use App\Models\Workspaces\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Show and change the limits a workspace puts on all its agents. */
final class AgentPolicyController extends Controller
{
    /** Show them. */
    public function show(Workspace $workspace): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AgentView]);

        return ApiResponse::success(['policy' => AgentPolicyResource::make(AgentPolicy::for($workspace->id))]);
    }

    /** Change them. */
    public function update(AgentPolicyRequest $request, Workspace $workspace, RecordAuditEvent $audit): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AgentPolicyManage]);

        /** @var array<string, mixed> $changes */
        $changes = $request->validated();
        $policy = AgentPolicy::query()->updateOrCreate(['workspace_id' => $workspace->id], $changes);
        $audit->handle($workspace, AuditAction::AgentPolicyUpdated, $workspace, ['changed' => array_keys($changes)]);

        return ApiResponse::success(['policy' => AgentPolicyResource::make($policy)], 'Saved.');
    }
}
