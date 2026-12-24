<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Billing;

use App\Data\Billing\InvoiceData;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Resources\Billing\InvoiceResource;
use App\Http\Responses\ApiResponse;
use App\Models\Billing\Subscription;
use App\Models\Workspaces\Workspace;
use App\Services\Billing\Payments\PaymentManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Show the next charge before it lands. */
final class UpcomingInvoiceController extends Controller
{
    /** Show the upcoming invoice, or null when nothing will be billed again. */
    public function show(Workspace $workspace, PaymentManager $payments): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::BillingView]);

        $subscription = $workspace->liveSubscription();
        $invoice = $subscription instanceof Subscription ? $payments->driver($subscription->gateway)->upcomingInvoice($workspace) : null;

        return ApiResponse::success(['invoice' => $invoice instanceof InvoiceData ? InvoiceResource::make($invoice) : null]);
    }
}
