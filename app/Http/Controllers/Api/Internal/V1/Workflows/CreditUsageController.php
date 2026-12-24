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

/** Show where the credits went: by day, by kind of work, the workflows and agents that spent most, and the models used. */
final class CreditUsageController
{
    /** Show it, for the last month by default. Which members spent most is only for those who manage billing. */
    public function index(Request $request, Workspace $workspace, WorkspaceUsage $usage): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::BillingView]);
        $request->validate(['days' => ['sometimes', 'integer', 'min:1', 'max:365']]);

        $days = $request->integer('days', 30);

        return ApiResponse::success([
            ...$usage->creditUsage($workspace->id, $days),
            'top_members' => Gate::allows('perform', [$workspace, Permission::BillingManage]) ? $usage->topMembers($workspace->id, $days) : null,
        ]);
    }
}
