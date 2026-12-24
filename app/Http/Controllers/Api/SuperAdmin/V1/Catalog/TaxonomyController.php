<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Catalog;

use App\Http\Requests\Admin\ReasonRequest;
use App\Http\Responses\ApiResponse;
use App\Services\Admin\Catalog\Taxonomy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/** List, add, change and remove the functions and vendors apps are filed under. */
final readonly class TaxonomyController
{
    public function __construct(private Taxonomy $taxonomy) {}

    /** List both. */
    public function index(): JsonResponse
    {
        return ApiResponse::success($this->taxonomy->all());
    }

    /** Add one. */
    public function store(ReasonRequest $request, string $kind): JsonResponse
    {
        /** @var array<string, mixed> $data */
        $data = $request->validate(['slug' => ['required', 'string', 'max:60', 'alpha_dash', Rule::unique($kind === 'functions' ? 'catalog_functions' : 'catalog_vendors', 'slug')], 'label' => ['required', 'string', 'max:80'], 'sort_order' => ['sometimes', 'integer', 'min:0']]);

        return ApiResponse::created($this->taxonomy->create($request->admin(), $kind, array_diff_key($data, ['reason' => true]), $request->reason())->toArray());
    }

    /** Rename or reorder one. */
    public function update(ReasonRequest $request, string $kind, string $id): JsonResponse
    {
        /** @var array<string, mixed> $data */
        $data = $request->validate(['label' => ['sometimes', 'string', 'max:80'], 'sort_order' => ['sometimes', 'integer', 'min:0']]);

        return ApiResponse::success($this->taxonomy->update($request->admin(), $kind, $id, array_diff_key($data, ['reason' => true]), $request->reason())->toArray());
    }

    /** Remove one no app uses. */
    public function destroy(ReasonRequest $request, string $kind, string $id): Response
    {
        $this->taxonomy->delete($request->admin(), $kind, $id, $request->reason());

        return ApiResponse::noContent();
    }
}
