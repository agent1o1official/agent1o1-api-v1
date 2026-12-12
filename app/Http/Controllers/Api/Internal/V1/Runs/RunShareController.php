<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Runs;

use App\Actions\Runs\RevokeRunShare;
use App\Actions\Runs\ShareRun;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Runs\ShareRunRequest;
use App\Http\Resources\Runs\RunShareResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Runs\Run;
use App\Models\Workspaces\Workspace;
use App\Services\Runs\RunShares;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** See, turn on, change and take down a run's public link. */
final class RunShareController extends Controller
{
    /** Show the link and what it may be set to. */
    public function show(Workspace $workspace, Run $run, RunShares $shares): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::RunView]);
        abort_if($run->workspace_id !== $workspace->id, 404);

        $share = $run->share()->first();

        return ApiResponse::success([
            'share' => $share === null ? null : RunShareResource::make($share),
            'can_share' => $shares->canShare($run),
            'can_remove_branding' => $shares->canRemoveBranding($run),
            'expiry_days' => RunShares::EXPIRY_DAYS,
        ]);
    }

    /** Turn the link on or change what it shows. */
    public function update(ShareRunRequest $request, Workspace $workspace, Run $run, #[CurrentUser] User $user, ShareRun $shareRun): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::RunShare]);
        abort_if($run->workspace_id !== $workspace->id, 404);

        return ApiResponse::success(['share' => RunShareResource::make($shareRun->handle($run, $user, $request->settings()))], 'Link ready.');
    }

    /** Take the link down. */
    public function destroy(Workspace $workspace, Run $run, RevokeRunShare $revoke): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::RunShare]);
        abort_if($run->workspace_id !== $workspace->id, 404);

        $share = $run->share()->first();

        return ApiResponse::success(['share' => $share === null ? null : RunShareResource::make($revoke->handle($share))], 'Link turned off.');
    }
}
