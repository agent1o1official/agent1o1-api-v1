<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Models;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Requests\Admin\ReasonRequest;
use App\Http\Resources\Admin\Models\SuperAdminModelPriceResource;
use App\Http\Responses\ApiResponse;
use App\Models\Ai\ModelPrice;
use App\Services\Admin\Models\Operations\ModelHealthReport;
use App\Services\Admin\Models\SuperAdminModelPriceService;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

class SuperAdminModelPriceController
{
    public function __construct(private readonly SuperAdminModelPriceService $prices) {}

    public function index(AdminRequest $request): JsonResponse
    {
        $prices = ModelPrice::query()
            ->when($request->filled('provider'), fn (Builder $query): Builder => $query->where('provider', $request->string('provider')))
            ->when($request->filled('q'), fn (Builder $query): Builder => $query->whereLike('model_id', '%'.addcslashes($request->string('q')->toString(), '\\%_').'%'))
            ->when($request->boolean('stale'), fn (Builder $query): Builder => $query->where(fn (Builder $inner) => $inner
                ->whereNull('checked_at')
                ->orWhere('checked_at', '<', now()->subDays(ModelHealthReport::STALE_PRICE_DAYS))))
            ->orderBy('provider')
            ->orderBy('model_id')
            ->limit(1000)
            ->get();

        return ApiResponse::success(['prices' => SuperAdminModelPriceResource::collection($prices)]);
    }

    public function destroy(ReasonRequest $request, ModelPrice $price): Response
    {
        $this->prices->remove($request->admin(), $price, $request->string('reason')->toString());

        return ApiResponse::noContent();
    }
}
