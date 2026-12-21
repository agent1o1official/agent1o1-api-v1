<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Orb;

use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Resources\Orb\AppResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use App\Services\Orb\Capabilities\AppCapabilities;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** The apps Orb can work in for the member, and through which account: what the Apps panel shows. */
final class AppController extends Controller
{
    /** List them. */
    public function index(Workspace $workspace, #[CurrentUser] User $user, AppCapabilities $capabilities): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AssistantUse]);

        return ApiResponse::success(['apps' => AppResource::collection($capabilities->apps($workspace->id, $user->id))]);
    }
}
