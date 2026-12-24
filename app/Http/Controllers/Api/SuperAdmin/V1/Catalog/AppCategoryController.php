<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Catalog;

use App\Http\Requests\Admin\CatalogChangeRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Integrations\NodeCategory;
use App\Services\Admin\Catalog\CatalogAdmin;
use Illuminate\Http\JsonResponse;

/** List the editor's app categories, and change one, including its status for an outage. */
final readonly class AppCategoryController
{
    public function __construct(private CatalogAdmin $catalog) {}

    /** List them. */
    public function index(): JsonResponse
    {
        return ApiResponse::success(NodeCategory::query()->orderBy('sort_order')->orderBy('name')->get()->toArray());
    }

    /** Change one. */
    public function update(CatalogChangeRequest $request, NodeCategory $category): JsonResponse
    {
        return ApiResponse::success($this->catalog->change($request->admin(), $category, $request->changes(), 'catalog.category.updated', $request->reasonGiven())->toArray());
    }
}
