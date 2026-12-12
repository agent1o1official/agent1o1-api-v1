<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Billing;

use App\Actions\Billing\PreviewPlanChange;
use App\Data\Billing\InvoiceData;
use App\Enums\Billing\BillingInterval;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Billing\PreviewPlanChangeRequest;
use App\Http\Resources\Billing\InvoiceResource;
use App\Http\Responses\ApiResponse;
use App\Models\Billing\Plan;
use App\Models\Workspaces\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Preview plan changes. */
final class PlanChangePreviewController extends Controller
{
    /** Show the prorated invoice a change would produce, or null when it can't be previewed. */
    public function show(PreviewPlanChangeRequest $request, Workspace $workspace, PreviewPlanChange $previewPlanChange): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::BillingView]);

        $invoice = $previewPlanChange->handle(
            $workspace,
            Plan::query()->findOrFail($request->string('plan_id')->toString()),
            $request->enum('interval', BillingInterval::class) ?? BillingInterval::Monthly,
        );

        return ApiResponse::success(['invoice' => $invoice instanceof InvoiceData ? InvoiceResource::make($invoice) : null]);
    }
}
