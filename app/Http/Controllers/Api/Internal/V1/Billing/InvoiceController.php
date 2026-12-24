<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Billing;

use App\Contracts\Billing\PaymentDriver;
use App\Data\Billing\InvoiceData;
use App\Enums\Billing\PaymentGateway;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Resources\Billing\InvoiceResource;
use App\Http\Responses\ApiResponse;
use App\Models\Workspaces\Workspace;
use App\Services\Billing\Payments\PaymentManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Show a workspace's invoices from the gateway that bills it.
 *
 * Open invoices are included: an unpaid one is what a customer needs to see after a failed charge.
 */
final class InvoiceController extends Controller
{
    /** List invoices newest first; walk on with meta.next_cursor. */
    public function index(Request $request, Workspace $workspace, PaymentManager $payments): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::BillingView]);

        $driver = $this->driverFor($workspace, $payments);
        $cursor = $request->query('cursor');
        $page = $driver?->invoices($workspace, min(max($request->integer('per_page', 24), 1), 100), is_string($cursor) ? $cursor : null);

        return ApiResponse::success(
            ['invoices' => InvoiceResource::collection($page->invoices ?? []), 'next_cursor' => $page?->nextCursor, 'has_more' => $page?->nextCursor !== null],
        );
    }

    /** Show one invoice; another workspace's invoice is not found. */
    public function show(Workspace $workspace, string $invoiceId, PaymentManager $payments): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::BillingView]);

        $invoice = $this->driverFor($workspace, $payments)?->findInvoice($workspace, $invoiceId);

        return $invoice instanceof InvoiceData
            ? ApiResponse::success(['invoice' => InvoiceResource::make($invoice)])
            : ApiResponse::notFound('Invoice not found.');
    }

    /** Get the driver of the gateway that bills the workspace: its subscription's, or the one it has a customer at. */
    private function driverFor(Workspace $workspace, PaymentManager $payments): ?PaymentDriver
    {
        $gateway = $workspace->liveSubscription()->gateway
            ?? $workspace->billingCustomers()->latest()->first()?->gateway;

        $driver = $gateway instanceof PaymentGateway ? $payments->driver($gateway) : null;

        return $driver?->isConfigured() ? $driver : null;
    }
}
