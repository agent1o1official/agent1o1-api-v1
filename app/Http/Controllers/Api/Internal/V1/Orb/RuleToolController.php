<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Orb;

use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Resources\Orb\RuleToolResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use App\Services\Orb\Capabilities\RuleTools;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** The actions a member's rules can cover, for picking one when adding a rule. */
final class RuleToolController extends Controller
{
    /** List them, each with the member's current rule. */
    public function index(Workspace $workspace, #[CurrentUser] User $user, RuleTools $tools): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AssistantUse]);

        return ApiResponse::success(['tools' => RuleToolResource::collection($tools->available($workspace, $user))]);
    }
}
