<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Billing;

use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Resources\Billing\PlanResource;
use App\Http\Responses\ApiResponse;
use App\Models\Billing\Plan;
use App\Models\Workspaces\Workspace;
use App\Services\Billing\Payments\PaymentManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Show the plan catalogue. */
final class PlanController extends Controller
{
    /** List the plans on sale in display order, and which gateways take payments now. */
    public function index(Workspace $workspace, PaymentManager $payments): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::BillingView]);

        $plans = Plan::query()->where('is_active', true)->where('is_public', true)->whereNull('archived_at')->orderBy('sort_order')->get();

        return ApiResponse::success(['plans' => PlanResource::collection($plans), 'payments' => $payments->summary()]);
    }
}
