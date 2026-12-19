<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Templates;

use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use App\Services\Templates\GettingStarted;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/** The home page's checklist for a new workspace. */
final class GettingStartedController extends Controller
{
    /** Show it. */
    public function show(Workspace $workspace, #[CurrentUser] User $user, GettingStarted $gettingStarted): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::RunView]);

        return ApiResponse::success(['getting_started' => $gettingStarted->for($workspace, $user)]);
    }

    /** Hide it for the member. */
    public function destroy(Workspace $workspace, #[CurrentUser] User $user, GettingStarted $gettingStarted): Response
    {
        Gate::authorize('perform', [$workspace, Permission::RunView]);
        $gettingStarted->dismiss($workspace, $user);

        return ApiResponse::noContent();
    }
}
