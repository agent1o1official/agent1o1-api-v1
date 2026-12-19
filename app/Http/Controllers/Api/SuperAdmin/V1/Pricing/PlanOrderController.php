<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Pricing;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Responses\ApiResponse;
use App\Services\Admin\Pricing\PlanCatalog;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Http\JsonResponse;

/** Put plans in order. */
final readonly class PlanOrderController
{
    public function __construct(private PlanCatalog $plans) {}

    /** Order them. */
    public function update(AdminRequest $request): JsonResponse
    {
        $request->validate(['plan_ids' => ['required', 'array', 'min:1'], 'plan_ids.*' => ['uuid', 'distinct']]);
        $this->plans->reorder($request->admin(), Cast::strings($request->array('plan_ids')));

        return ApiResponse::success(null, 'Plans reordered.');
    }
}
