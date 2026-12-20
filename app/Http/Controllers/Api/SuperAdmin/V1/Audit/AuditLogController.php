<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Audit;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Resources\Admin\AuditLogResource;
use App\Http\Responses\ApiResponse;
use App\Models\Admin\SuperAdminAuditLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;

/** Browse the audit log. */
final readonly class AuditLogController
{
    /** List entries, newest first, by action, actor, subject or time. */
    public function index(AdminRequest $request): JsonResponse
    {
        $entries = SuperAdminAuditLog::query()->with('admin')
            ->when($request->filled('action'), fn (Builder $query): Builder => $query->whereLike('action', addcslashes($request->string('action')->toString(), '\\%_').'%'))
            ->when($request->filled('super_admin_id'), fn (Builder $query): Builder => $query->where('super_admin_id', $request->string('super_admin_id')->toString()))
            ->when($request->filled('subject_type'), fn (Builder $query): Builder => $query->where('subject_type', $request->string('subject_type')->toString()))
            ->when($request->filled('subject_id'), fn (Builder $query): Builder => $query->where('subject_id', $request->string('subject_id')->toString()))
            ->when($request->filled('from'), fn (Builder $query): Builder => $query->where('created_at', '>=', $request->date('from')))
            ->when($request->filled('to'), fn (Builder $query): Builder => $query->where('created_at', '<=', $request->date('to')))
            ->orderByDesc('sequence')
            ->paginate($request->perPage(50));

        return ApiResponse::paginated(AuditLogResource::collection($entries));
    }

    /** Show one. */
    public function show(SuperAdminAuditLog $log): JsonResponse
    {
        return ApiResponse::success(AuditLogResource::make($log->load('admin'))->resolve());
    }
}
