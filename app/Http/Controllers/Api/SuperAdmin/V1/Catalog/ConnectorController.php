<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Catalog;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Requests\Admin\CatalogChangeRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Integrations\Connector;
use App\Services\Admin\Catalog\CatalogAdmin;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;

/** List connectors with how many accounts use them, and switch or curate one. */
final readonly class ConnectorController
{
    public function __construct(private CatalogAdmin $catalog) {}

    /** List them. */
    public function index(AdminRequest $request): JsonResponse
    {
        $search = $request->string('q')->toString();

        return ApiResponse::success(Connector::query()->withCount('credentials')
            ->when($search !== '', fn (Builder $query): Builder => $query->where(fn (Builder $inner): Builder => $inner->whereLike('key', '%'.addcslashes($search, '\\%_').'%')->orWhereLike('name', '%'.addcslashes($search, '\\%_').'%')))
            ->when($request->filled('active'), fn (Builder $query): Builder => $query->where('is_active', $request->boolean('active')))
            ->orderBy('sort_order')->orderBy('name')->get(['id', 'key', 'name', 'description', 'icon', 'color', 'category', 'auth_type', 'is_active', 'is_featured', 'sort_order'])->toArray());
    }

    /** Change one. */
    public function update(CatalogChangeRequest $request, Connector $connector): JsonResponse
    {
        return ApiResponse::success($this->catalog->change($request->admin(), $connector, $request->changes(), 'catalog.connector.updated', $request->reasonGiven())->only(['id', 'key', 'name', 'is_active', 'is_featured', 'sort_order']));
    }
}
