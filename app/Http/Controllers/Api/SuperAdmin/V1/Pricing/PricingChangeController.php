<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Pricing;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Resources\Admin\AuditLogResource;
use App\Http\Responses\ApiResponse;
use App\Models\Admin\SuperAdminAuditLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;

/** Show the history of pricing changes, from the audit log. */
final readonly class PricingChangeController
{
    /** List them, newest first, for one plan when asked. */
    public function index(AdminRequest $request): JsonResponse
    {
        $entries = SuperAdminAuditLog::query()->with('admin')->whereLike('action', 'pricing.%')
            ->when($request->filled('plan_id'), fn (Builder $query): Builder => $query->where('subject_type', 'plan')->where('subject_id', $request->string('plan_id')->toString()))
            ->orderByDesc('sequence')->paginate($request->perPage(50));

        return ApiResponse::paginated(AuditLogResource::collection($entries));
    }
}
