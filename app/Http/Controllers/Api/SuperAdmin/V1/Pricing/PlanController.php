<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Pricing;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Requests\Admin\PlanRequest;
use App\Http\Requests\Admin\ReasonRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Billing\Plan;
use App\Services\Admin\Pricing\PlanCatalog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/** List, show, make, change and delete plans. */
final readonly class PlanController
{
    public function __construct(private PlanCatalog $plans) {}

    /** List every plan, archived ones on request. */
    public function index(AdminRequest $request): JsonResponse
    {
        return ApiResponse::success(Plan::query()->withCount(['subscriptions'])->unless($request->boolean('archived'), fn (Builder $query): Builder => $query->whereNull('archived_at'))->orderBy('sort_order')->get()->toArray());
    }

    /** Show one. */
    public function show(Plan $plan): JsonResponse
    {
        return ApiResponse::success($plan->loadCount('subscriptions')->toArray());
    }

    /** Make one, off sale until turned on. */
    public function store(PlanRequest $request): JsonResponse
    {
        return ApiResponse::created($this->plans->create($request->admin(), $request->details())->toArray(), 'Plan created. Turn it on when it is ready.');
    }

    /** Change one's details. */
    public function update(PlanRequest $request, Plan $plan): JsonResponse
    {
        return ApiResponse::success($this->plans->update($request->admin(), $plan, $request->details(), $request->filled('reason') ? $request->string('reason')->toString() : null)->toArray(), 'Plan updated.');
    }

    /** Delete one nobody ever had. */
    public function destroy(ReasonRequest $request, Plan $plan): Response
    {
        $this->plans->delete($request->admin(), $plan, $request->reason());

        return ApiResponse::noContent();
    }
}
