<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Pricing;

use App\Http\Requests\Admin\ReasonRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Billing\PricingCoupon;
use App\Services\Admin\Pricing\Coupons;
use Illuminate\Http\JsonResponse;

/** Switch a discount code on or off. */
final readonly class CouponActivationController
{
    public function __construct(private Coupons $coupons) {}

    /** Switch it on. */
    public function store(ReasonRequest $request, PricingCoupon $coupon): JsonResponse
    {
        return ApiResponse::success($this->coupons->setActive($request->admin(), $coupon, true, $request->reason())->toArray());
    }

    /** Switch it off. */
    public function destroy(ReasonRequest $request, PricingCoupon $coupon): JsonResponse
    {
        return ApiResponse::success($this->coupons->setActive($request->admin(), $coupon, false, $request->reason())->toArray());
    }
}
