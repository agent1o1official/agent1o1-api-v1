<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Approvals;

use App\Actions\Approvals\ResolveApprovals;
use App\Http\Controllers\Controller;
use App\Http\Requests\Approvals\DecideApprovalsRequest;
use App\Http\Resources\Approvals\ApprovalResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;

/** Decide many approvals at once. */
final class ApprovalDecisionBatchController extends Controller
{
    /** Decide each one; ones that can't be decided here are listed with the reason. */
    public function store(DecideApprovalsRequest $request, Workspace $workspace, #[CurrentUser] User $user, ResolveApprovals $resolve): JsonResponse
    {
        $result = $resolve->handle($workspace->id, $user, $request->decisions());

        return ApiResponse::success([
            'approvals' => ApprovalResource::collection($result['decided']),
            'skipped' => $result['skipped'],
        ], count($result['decided']).' decided, '.count($result['skipped']).' skipped.');
    }
}
