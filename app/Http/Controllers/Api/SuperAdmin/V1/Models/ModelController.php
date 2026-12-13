<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Models;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Requests\Admin\ModelCatalogRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Ai\ModelCatalog;
use App\Services\Admin\Models\ModelAdmin;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;

/** List, show, add and change catalogue models. */
final readonly class ModelController
{
    public function __construct(private ModelAdmin $models) {}

    /** List them, with their routes. */
    public function index(AdminRequest $request): JsonResponse
    {
        $search = $request->string('q')->toString();

        return ApiResponse::success(ModelCatalog::query()->with('routes')
            ->when($search !== '', fn (Builder $query): Builder => $query->where(fn (Builder $inner): Builder => $inner->whereLike('slug', "%{$search}%")->orWhereLike('display_name', "%{$search}%")))
            ->orderBy('sort_order')->orderBy('display_name')->get()->toArray());
    }

    /** Show one. */
    public function show(ModelCatalog $model): JsonResponse
    {
        return ApiResponse::success($model->load('routes')->toArray());
    }

    /** Add one. */
    public function store(ModelCatalogRequest $request): JsonResponse
    {
        return ApiResponse::created($this->models->save($request->admin(), new ModelCatalog, $request->details(), 'models.model')->toArray());
    }

    /** Change one, including retiring it for a replacement. */
    public function update(ModelCatalogRequest $request, ModelCatalog $model): JsonResponse
    {
        return ApiResponse::success($this->models->save($request->admin(), $model, $request->details(), 'models.model')->toArray());
    }
}
