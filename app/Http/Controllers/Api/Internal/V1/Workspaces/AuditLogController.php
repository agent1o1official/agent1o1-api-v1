<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Workspaces;

use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workspaces\IndexAuditLogsRequest;
use App\Http\Resources\Workspaces\AuditLogResource;
use App\Http\Responses\ApiResponse;
use App\Models\Workspaces\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Show a workspace's audit trail. */
final class AuditLogController extends Controller
{
    /** List the entries, newest first, filtered by action, actor and date. */
    public function index(IndexAuditLogsRequest $request, Workspace $workspace): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AuditLogView]);

        $logs = $workspace->auditLogs()->latest('created_at')->latest('id');

        if ($request->filled('action')) {
            $logs->where('action', $request->string('action')->toString());
        }

        if ($request->filled('actor_id')) {
            $logs->where('actor_id', $request->string('actor_id')->toString());
        }

        if (($from = $request->createdFrom()) instanceof CarbonImmutable) {
            $logs->where('created_at', '>=', $from);
        }

        if (($until = $request->createdUntil()) instanceof CarbonImmutable) {
            $logs->where('created_at', '<=', $until);
        }

        return ApiResponse::paginated(AuditLogResource::collection($logs->paginate($request->integer('per_page', 25))));
    }
}
