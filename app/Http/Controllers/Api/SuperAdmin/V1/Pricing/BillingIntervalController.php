<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Pricing;

use App\Http\Requests\Admin\ReasonRequest;
use App\Http\Responses\ApiResponse;
use App\Services\Admin\Pricing\BillingPolicies;
use Illuminate\Http\JsonResponse;

/** Show and switch which billing intervals are on sale across every plan. */
final readonly class BillingIntervalController
{
    public function __construct(private BillingPolicies $policies) {}

    /** Show them. */
    public function index(): JsonResponse
    {
        return ApiResponse::success($this->policies->intervals());
    }

    /** Switch them; what was already bought is untouched. */
    public function update(ReasonRequest $request): JsonResponse
    {
        /** @var array<string, mixed> $states */
        $states = $request->validate(['monthly' => ['sometimes', 'boolean'], 'quarterly' => ['sometimes', 'boolean'], 'yearly' => ['sometimes', 'boolean'], 'lifetime' => ['sometimes', 'boolean']]);
        $this->policies->update($request->admin(), 'billing.intervals.', $states, 'pricing.intervals.updated', $request->reason());

        return ApiResponse::success($this->policies->intervals());
    }
}
