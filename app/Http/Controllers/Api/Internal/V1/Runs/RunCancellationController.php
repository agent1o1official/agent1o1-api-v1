<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Runs;

use App\Actions\Runs\CancelRun;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Resources\Runs\RunResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Runs\Run;
use App\Models\Workspaces\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Stop a run. */
final class RunCancellationController extends Controller
{
    /** Cancel it and everything it started. */
    public function store(Workspace $workspace, Run $run, #[CurrentUser] User $user, CancelRun $cancel): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::RunTrigger]);
        abort_if($run->workspace_id !== $workspace->id, 404);

        return ApiResponse::success(['run' => RunResource::make($cancel->handle($run, $user)->load('nodeRuns.creditTransaction'))], 'Run cancelled.');
    }
}
