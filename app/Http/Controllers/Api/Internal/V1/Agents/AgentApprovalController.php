<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Agents;

use App\Enums\Approvals\ApprovalStatus;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Approvals\IndexApprovalsRequest;
use App\Http\Resources\Approvals\ApprovalResource;
use App\Http\Responses\ApiResponse;
use App\Models\Agents\Agent;
use App\Models\Workspaces\Workspace;
use App\Services\Agents\AgentApprovals;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** The actions one agent asked to take and what was decided, for its own page. */
final class AgentApprovalController extends Controller
{
    /** List them, pending by default and oldest first. */
    public function index(IndexApprovalsRequest $request, Workspace $workspace, Agent $agent, AgentApprovals $approvals): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AgentView]);
        abort_if($agent->workspace_id !== $workspace->id, 404);

        $status = $request->enum('status', ApprovalStatus::class) ?? ApprovalStatus::Pending;

        $page = $approvals->for($agent)
            ->where('status', $status)
            ->when($status === ApprovalStatus::Pending, fn (Builder $query): Builder => $query->oldest('requested_at'), fn (Builder $query): Builder => $query->latest('requested_at'))
            ->paginate($request->integer('per_page', 25))
            ->withQueryString();

        return ApiResponse::paginated(ApprovalResource::collection($page));
    }
}
