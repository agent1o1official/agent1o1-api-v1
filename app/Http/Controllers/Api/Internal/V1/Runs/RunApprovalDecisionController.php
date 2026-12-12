<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Runs;

use App\Actions\Approvals\ResolveApproval;
use App\Http\Controllers\Controller;
use App\Http\Requests\Approvals\DecideApprovalRequest;
use App\Http\Resources\Approvals\ApprovalResource;
use App\Http\Responses\ApiResponse;
use App\Models\Approvals\Approval;
use App\Models\Auth\User;
use App\Models\Runs\Run;
use App\Models\Workspaces\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;

/** Decide an approval a run is waiting on, at the run's own address. */
final class RunApprovalDecisionController extends Controller
{
    /** Approve or reject it. */
    public function store(DecideApprovalRequest $request, Workspace $workspace, Run $run, Approval $approval, #[CurrentUser] User $user, ResolveApproval $resolve): JsonResponse
    {
        abort_if($run->workspace_id !== $workspace->id || $approval->run_id !== $run->id, 404);
        abort_unless($approval->canBeDecidedBy($user), 403, 'You are not one of the people who can decide this.');

        return ApiResponse::success(['approval' => ApprovalResource::make($resolve->handle($approval, $request->approves(), $user, $request->note(), $request->approvalInputs()))]);
    }
}
