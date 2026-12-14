<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Models;

use App\Http\Requests\Admin\Models\SetPriceRequest;
use App\Http\Resources\Admin\Models\SuperAdminModelPriceResource;
use App\Http\Responses\ApiResponse;
use App\Services\Admin\Models\SuperAdminModelPriceService;
use Illuminate\Http\JsonResponse;

class SuperAdminModelPriceUpsertController
{
    public function __construct(private readonly SuperAdminModelPriceService $prices) {}

    /**
     * Sets the price of a backend model, creating it if there is none. The
     * `config` source is only for the import, so it cannot be chosen here.
     */
    public function update(SetPriceRequest $request): JsonResponse
    {
        /** @var array{provider: string, model_id: string, input_per_mtok: float|int|string, output_per_mtok: float|int|string, cache_read_per_mtok?: float|int|string|null, cache_write_per_mtok?: float|int|string|null, long_context_threshold?: int|string|null, long_input_per_mtok?: float|int|string|null, long_output_per_mtok?: float|int|string|null, source: string, status?: string|null, notes?: string|null} $payload */
        $payload = $request->fields();
        $price = $this->prices->set($request->admin(), $payload, $request->string('reason')->toString());

        return ApiResponse::success(new SuperAdminModelPriceResource($price)->resolve($request), 'Price saved.');
    }
}
