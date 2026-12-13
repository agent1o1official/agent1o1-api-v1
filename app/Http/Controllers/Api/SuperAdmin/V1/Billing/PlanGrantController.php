<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Billing;

use App\Enums\Billing\PlanGrantSource;
use App\Http\Requests\Admin\AdminRequest;
use App\Http\Requests\Admin\PlanGrantRequest;
use App\Http\Requests\Admin\StepUpRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Billing\Plan;
use App\Models\Billing\PlanGrant;
use App\Models\Workspaces\Workspace;
use App\Services\Admin\Billing\BillingExceptions;
use Illuminate\Http\JsonResponse;

/** List, comp and withdraw a workspace's plan time. */
final readonly class PlanGrantController
{
    public function __construct(private BillingExceptions $billing) {}

    /** List the workspace's plan grants. */
    public function index(AdminRequest $request, Workspace $workspace): JsonResponse
    {
        return ApiResponse::success(array_values($workspace->planGrants()->with('plan')->latest()->get()->map(fn (PlanGrant $grant): array => $this->grant($grant))->all()));
    }

    /** Comp plan time. */
    public function store(PlanGrantRequest $request, Workspace $workspace): JsonResponse
    {
        $grant = $this->billing->grantPlanTime($request->admin(), $workspace, Plan::query()->findOrFail($request->string('plan_id')->toString()), $request->date('expires_at') ?? now(), $request->enum('source', PlanGrantSource::class) ?? PlanGrantSource::Manual, $request->reason());

        return ApiResponse::created($this->grant($grant->load('plan')), 'Plan time granted.');
    }

    /** Withdraw a grant. */
    public function destroy(StepUpRequest $request, PlanGrant $grant): JsonResponse
    {
        return ApiResponse::success($this->grant($this->billing->revokePlanGrant($request->admin(), $grant, $request->reason())->load('plan')), 'Plan grant withdrawn.');
    }

    /**
     * Shape a grant.
     *
     * @return array<string, mixed>
     */
    private function grant(PlanGrant $grant): array
    {
        return ['id' => $grant->id, 'plan' => $grant->plan?->name, 'source' => $grant->source->value, 'status' => $grant->status->value, 'payment_reference' => $grant->getAttribute('payment_reference'), 'granted_at' => $grant->granted_at, 'expires_at' => $grant->expires_at];
    }
}
