<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Catalog;

use App\Enums\Templates\TemplateType;
use App\Http\Requests\Admin\AdminRequest;
use App\Http\Requests\Admin\CatalogChangeRequest;
use App\Http\Requests\Admin\ReasonRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Templates\Template;
use App\Services\Admin\Catalog\CatalogAdmin;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/** List, curate and withdraw the templates offered to everyone. */
final readonly class PlatformTemplateController
{
    public function __construct(private CatalogAdmin $catalog) {}

    /** List them, by type. */
    public function index(AdminRequest $request): JsonResponse
    {
        return ApiResponse::success(Template::query()->whereNull('workspace_id')
            ->when($request->filled('type'), fn (Builder $query): Builder => $query->where('type', TemplateType::from($request->string('type')->toString())))
            ->orderBy('sort_order')->orderBy('name')->get(['id', 'type', 'name', 'slug', 'description', 'category', 'icon', 'color', 'is_featured', 'sort_order', 'usage_count', 'created_at'])->toArray());
    }

    /** Curate one: feature it, rename it or move it. */
    public function update(CatalogChangeRequest $request, Template $template): JsonResponse
    {
        return ApiResponse::success($this->catalog->change($request->admin(), $template, $request->changes(), 'catalog.template.updated', $request->reasonGiven())->only(['id', 'name', 'category', 'is_featured', 'sort_order']));
    }

    /** Withdraw one. */
    public function destroy(ReasonRequest $request, Template $template): Response
    {
        $this->catalog->unpublish($request->admin(), $template, $request->reason());

        return ApiResponse::noContent();
    }
}
