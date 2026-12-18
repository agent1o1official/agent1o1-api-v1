<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Templates;

use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Resources\Runs\RunResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use App\Services\Templates\HomeOverview;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** The home screen in one request. */
final class HomeOverviewController extends Controller
{
    /** Show it, over the last two weeks by default. */
    public function show(Request $request, Workspace $workspace, #[CurrentUser] User $user, HomeOverview $overview): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::RunView]);
        $request->validate(['days' => ['sometimes', 'integer', 'min:1', 'max:90']]);

        return ApiResponse::success([...$overview->for($workspace, $user, $request->integer('days', 14), Gate::allows('perform', [$workspace, Permission::BillingView])), 'recent_runs' => RunResource::collection($overview->recentRuns($workspace))]);
    }
}
