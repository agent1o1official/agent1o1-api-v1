<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Workflows;

use App\Actions\Workflows\RetryWorkflowRun;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workflows\RetryRunRequest;
use App\Http\Resources\Runs\RunResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Runs\Run;
use App\Models\Workspaces\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Run a finished workflow run again. */
final class RunRetryController extends Controller
{
    /** Retry it as a new run, from the start or one step. */
    public function store(RetryRunRequest $request, Workspace $workspace, Run $run, #[CurrentUser] User $user, RetryWorkflowRun $retry): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::RunTrigger]);
        abort_if($run->workspace_id !== $workspace->id, 404);

        $again = $retry->handle($run, $user, $request->filled('from_node_key') ? $request->string('from_node_key')->toString() : null);

        return ApiResponse::success(['run' => RunResource::make($again->load('nodeRuns.creditTransaction'))], 'Run retried.', 202);
    }
}
