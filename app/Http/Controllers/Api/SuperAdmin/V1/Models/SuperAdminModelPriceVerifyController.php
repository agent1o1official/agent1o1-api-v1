<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Models;

use App\Http\Requests\Admin\ReasonRequest;
use App\Http\Resources\Admin\Models\SuperAdminModelPriceResource;
use App\Http\Responses\ApiResponse;
use App\Models\Ai\ModelPrice;
use App\Services\Admin\Models\SuperAdminModelPriceService;
use Illuminate\Http\JsonResponse;

class SuperAdminModelPriceVerifyController
{
    public function __construct(private readonly SuperAdminModelPriceService $prices) {}

    /**
     * Confirms an existing price against the provider without changing it.
     */
    public function store(ReasonRequest $request, ModelPrice $price): JsonResponse
    {
        $price = $this->prices->verify($request->admin(), $price, $request->string('reason')->toString());

        return ApiResponse::success(new SuperAdminModelPriceResource($price)->resolve($request), 'Price verified.');
    }
}
