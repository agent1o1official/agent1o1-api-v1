<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Workflows;

use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workflows\ContinueRunRequest;
use App\Http\Resources\Runs\RunResource;
use App\Http\Responses\ApiResponse;
use App\Models\Runs\Run;
use App\Models\Workspaces\Workspace;
use App\Services\Workflows\Engine\WorkflowRunner;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Carry a debug run on from a breakpoint. */
final class RunContinueController extends Controller
{
    /** Continue to the next breakpoint, or one step. */
    public function store(ContinueRunRequest $request, Workspace $workspace, Run $run, WorkflowRunner $runner): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::RunTrigger]);
        abort_if($run->workspace_id !== $workspace->id, 404);

        $runner->continueFromBreakpoint($run, $request->string('mode')->toString() === 'step');

        return ApiResponse::success(['run' => RunResource::make($run->refresh()->load('nodeRuns.creditTransaction'))], 'Run continued.');
    }
}
