<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Billing;

use App\Http\Requests\Admin\RefundRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Workspaces\Workspace;
use App\Services\Admin\Billing\BillingExceptions;
use Illuminate\Http\JsonResponse;

/** Refund one of a workspace's payments. */
final readonly class RefundController
{
    public function __construct(private BillingExceptions $billing) {}

    /** Refund it. */
    public function store(RefundRequest $request, Workspace $workspace): JsonResponse
    {
        return ApiResponse::success($this->billing->refund($request->admin(), $workspace, $request->string('payment_reference')->toString(), $request->filled('amount_cents') ? $request->integer('amount_cents') : null, $request->reason()), 'Refund issued.');
    }
}
