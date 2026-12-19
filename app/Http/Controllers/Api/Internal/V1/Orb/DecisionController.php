<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Orb;

use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Resources\Approvals\ApprovalResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use App\Services\Orb\Decisions\Decisions;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** List the decisions waiting on the member. */
final class DecisionController extends Controller
{
    private const int LIMIT = 100;

    /** List them, oldest first. */
    public function index(Workspace $workspace, #[CurrentUser] User $user, Decisions $decisions): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AssistantUse]);

        $waiting = $decisions->for($workspace, $user)->pending()->oldest('requested_at')->limit(self::LIMIT)->get();

        return ApiResponse::success(['decisions' => ApprovalResource::collection($waiting)]);
    }
}
