<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Billing;

use App\Actions\Billing\UpdateCreditOverage;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Billing\UpdateCreditOverageRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Workspaces\Workspace;
use App\Services\Billing\Credits\CreditOverage;
use App\Services\Billing\Credits\UsagePeriods;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/**
 * Show and change a workspace's overage.
 *
 * credits_remaining is what a run is gated on once credits hit zero; null means unlimited.
 */
final class CreditOverageController extends Controller
{
    /** Show the overage settings and this period's use. */
    public function show(Workspace $workspace, CreditOverage $overage, UsagePeriods $usagePeriods): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::BillingView]);

        return ApiResponse::success(['overage' => $this->state($workspace, $overage, $usagePeriods)]);
    }

    /** Turn overage on or off, and set its limit. */
    public function update(UpdateCreditOverageRequest $request, Workspace $workspace, UpdateCreditOverage $updateCreditOverage, CreditOverage $overage, UsagePeriods $usagePeriods): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::BillingManage]);

        $updateCreditOverage->handle(
            $workspace,
            $request->boolean('enabled'),
            $request->filled('limit') ? $request->integer('limit') : null,
            $request->has('limit'),
        );

        return ApiResponse::success(['overage' => $this->state($workspace->refresh(), $overage, $usagePeriods)], 'Credit overage updated.');
    }

    /**
     * Get the overage state for the API.
     *
     * @return array<string, mixed>
     */
    private function state(Workspace $workspace, CreditOverage $overage, UsagePeriods $usagePeriods): array
    {
        $period = $usagePeriods->current($workspace);

        return [
            'available' => $overage->isAvailableTo($workspace),
            'enabled' => $workspace->credit_overage_enabled,
            'limit' => $workspace->credit_overage_limit,
            'effective_limit' => $overage->effectiveLimitFor($workspace),
            'maximum_limit' => $overage->maximumLimit(),
            'credits_used' => $period->overage_credits_used,
            'credits_remaining' => $overage->remainingFor($workspace, $period),
            'overage_credit_value_usd' => config()->float('billing.overage.credit_value_usd'),
        ];
    }
}
