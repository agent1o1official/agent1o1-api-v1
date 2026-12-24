<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Orb;

use App\Enums\Workspaces\Permission;
use App\Exceptions\Approvals\ApprovalClosed;
use App\Http\Controllers\Controller;
use App\Http\Requests\Orb\DecideRequest;
use App\Http\Resources\Approvals\ApprovalResource;
use App\Http\Responses\ApiResponse;
use App\Models\Approvals\Approval;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use App\Services\Orb\Decisions\Decisions;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Decline the action. */
final class DecisionDeclineController extends Controller
{
    /**
     * Decide it.
     *
     * @throws ApprovalClosed
     */
    public function store(DecideRequest $request, Workspace $workspace, Approval $approval, #[CurrentUser] User $user, Decisions $decisions): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AssistantUse]);
        abort_unless($decisions->belongsTo($approval, $workspace, $user), 404);

        $decided = $decisions->decide($approval, $user, allow: false, note: $request->note());

        return ApiResponse::success(['decision' => ApprovalResource::make($decided['approval'])], 'Declined.');
    }
}
