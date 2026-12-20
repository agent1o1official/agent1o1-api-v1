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
use Illuminate\Validation\Rule;

/** List templates (the platform's, or workspaces' to pick one to publish), and curate and hide the platform's. */
final readonly class PlatformTemplateController
{
    public function __construct(private CatalogAdmin $catalog) {}

    /** List them by type: the platform's (default), workspaces' or all, hidden or shown, a search and at most 200. */
    public function index(AdminRequest $request): JsonResponse
    {
        $request->validate(['type' => ['sometimes', Rule::enum(TemplateType::class)], 'scope' => ['sometimes', 'in:platform,workspace,all'], 'hidden' => ['sometimes', 'boolean'], 'search' => ['sometimes', 'string', 'max:120']]);
        $scope = $request->string('scope', 'platform')->toString();
        $search = $request->string('search')->trim()->toString();

        return ApiResponse::success(Template::query()
            ->when($scope === 'platform', fn (Builder $query): Builder => $query->whereNull('workspace_id'))
            ->when($scope === 'workspace', fn (Builder $query): Builder => $query->whereNotNull('workspace_id'))
            ->when($request->filled('type'), fn (Builder $query): Builder => $query->where('type', $request->string('type')->toString()))
            ->when($request->has('hidden'), fn (Builder $query): Builder => $request->boolean('hidden') ? $query->whereNotNull('hidden_at') : $query->whereNull('hidden_at'))
            ->when($search !== '', fn (Builder $query): Builder => $query->where(fn (Builder $query): Builder => $query->whereLike('name', '%'.addcslashes($search, '\\%_').'%')->orWhereLike('category', '%'.addcslashes($search, '\\%_').'%')))
            ->orderByRaw('workspace_id is not null')->orderBy('sort_order')->orderBy('name')->limit(200)
            ->get(['id', 'workspace_id', 'type', 'name', 'slug', 'description', 'category', 'icon', 'color', 'is_featured', 'sort_order', 'usage_count', 'hidden_at', 'created_at'])->toArray());
    }

    /** Curate one: feature it, rename it or move it. */
    public function update(CatalogChangeRequest $request, Template $template): JsonResponse
    {
        return ApiResponse::success($this->catalog->change($request->admin(), $template, $request->changes(), 'catalog.template.updated', $request->reasonGiven())->only(['id', 'name', 'category', 'is_featured', 'sort_order']));
    }

    /** Hide one from everyone; publishing it shows it again. */
    public function destroy(ReasonRequest $request, Template $template): Response
    {
        $this->catalog->unpublish($request->admin(), $template, $request->reason());

        return ApiResponse::noContent();
    }
}
