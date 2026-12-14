<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Pricing;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Requests\Admin\ReasonRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Billing\PricingCoupon;
use App\Services\Admin\Pricing\Coupons;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\Rule;

/** List, show and create discount codes. */
final readonly class CouponController
{
    public function __construct(private Coupons $coupons) {}

    /** List them, newest first. */
    public function index(AdminRequest $request): JsonResponse
    {
        return ApiResponse::success(PricingCoupon::query()->latest()->paginate($request->perPage(50))->items());
    }

    /** Show one, with its use pulled fresh from Stripe. */
    public function show(PricingCoupon $coupon): JsonResponse
    {
        return ApiResponse::success($this->coupons->refreshRedemptions($coupon)->toArray());
    }

    /** Create one. */
    public function store(ReasonRequest $request): JsonResponse
    {
        /** @var array<string, mixed> $data */
        $data = $request->validate([
            'code' => ['required', 'string', 'max:40', 'regex:/^[A-Za-z0-9_-]+$/', Rule::unique('pricing_coupons', 'code')],
            'name' => ['required', 'string', 'max:80'],
            'percent_off' => ['required_without:amount_off', 'prohibits:amount_off', 'nullable', 'integer', 'min:1', 'max:100'],
            'amount_off' => ['required_without:percent_off', 'nullable', 'integer', 'min:1'],
            'currency' => ['nullable', 'string', 'size:3'],
            'duration' => ['required', 'in:once,repeating,forever'],
            'duration_in_months' => ['required_if:duration,repeating', 'nullable', 'integer', 'min:1', 'max:36'],
            'max_redemptions' => ['nullable', 'integer', 'min:1'],
            'expires_at' => ['nullable', 'date', 'after:now'],
            'plan_ids' => ['nullable', 'array'],
            'plan_ids.*' => ['uuid', 'exists:plans,id'],
        ]);

        return ApiResponse::created($this->coupons->create($request->admin(), $data, $request->reason())->toArray());
    }
}
