<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Models;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Requests\Admin\ModelPriceRequest;
use App\Http\Requests\Admin\StepUpRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Ai\ModelPrice;
use App\Services\Admin\Models\ModelAdmin;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/** List, set, verify and remove model prices. */
final readonly class ModelPriceController
{
    public function __construct(private ModelAdmin $models) {}

    /** List them, by provider or status. */
    public function index(AdminRequest $request): JsonResponse
    {
        return ApiResponse::success(ModelPrice::query()
            ->when($request->filled('provider'), fn (Builder $query): Builder => $query->where('provider', $request->string('provider')->toString()))
            ->when($request->filled('status'), fn (Builder $query): Builder => $query->where('status', $request->string('status')->toString()))
            ->orderBy('provider')->orderBy('model_id')->get()->toArray());
    }

    /** Set one, opening a new price version. */
    public function store(ModelPriceRequest $request): JsonResponse
    {
        return ApiResponse::success($this->models->setPrice($request->admin(), $request->price(), $request->reason())->toArray(), 'Price set.');
    }

    /** Mark one verified. */
    public function update(StepUpRequest $request, ModelPrice $price): JsonResponse
    {
        return ApiResponse::success($this->models->verifyPrice($request->admin(), $price, $request->reason())->toArray(), 'Price verified.');
    }

    /** Remove one. */
    public function destroy(StepUpRequest $request, ModelPrice $price): Response
    {
        $this->models->removePrice($request->admin(), $price, $request->reason());

        return ApiResponse::noContent();
    }
}
