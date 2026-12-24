<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Workflows;

use App\Enums\Workspaces\Permission;
use App\Http\Responses\ApiResponse;
use App\Models\Workspaces\Workspace;
use App\Services\Workflows\Usage\WorkspaceUsage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Show how runs went: totals, a daily series and the busiest workflows, for one workflow when asked. */
final class RunStatsController
{
    /** Show them, for the last 30 days by default. */
    public function index(Request $request, Workspace $workspace, WorkspaceUsage $usage): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::RunView]);
        $request->validate(['days' => ['sometimes', 'integer', 'min:1', 'max:365'], 'workflow_id' => ['sometimes', 'nullable', 'uuid']]);

        return ApiResponse::success($usage->runStats($workspace->id, $request->integer('days', 30), $request->filled('workflow_id') ? $request->string('workflow_id')->toString() : null));
    }
}
