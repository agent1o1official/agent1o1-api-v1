<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Billing;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Workspaces\Workspace;
use App\Services\Admin\Audit\AdminAudit;
use App\Services\Admin\Billing\BillingSummary;
use Illuminate\Http\JsonResponse;

/** Show a workspace's billing. */
final readonly class WorkspaceBillingController
{
    public function __construct(private BillingSummary $summary, private AdminAudit $audit) {}

    /** Show it; the look is audited. */
    public function show(AdminRequest $request, Workspace $workspace): JsonResponse
    {
        $this->audit->record($request->admin(), 'billing.viewed', $workspace);

        return ApiResponse::success($this->summary->of($workspace));
    }
}
