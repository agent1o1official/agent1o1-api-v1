<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Catalog;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Requests\Admin\CatalogChangeRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Integrations\CustomNode;
use App\Services\Admin\Catalog\CatalogAdmin;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;

/** List workspaces' custom nodes, and switch one off or on. */
final readonly class CustomNodeController
{
    public function __construct(private CatalogAdmin $catalog) {}

    /** List them, newest first, also only the switched-on or switched-off ones. */
    public function index(AdminRequest $request): JsonResponse
    {
        $page = CustomNode::query()->with('workspace')
            ->when($request->filled('workspace_id'), fn (Builder $query): Builder => $query->where('workspace_id', $request->string('workspace_id')->toString()))
            ->when($request->filled('active'), fn (Builder $query): Builder => $query->where('is_active', $request->boolean('active')))
            ->latest()->paginate($request->perPage());

        return ApiResponse::success(['data' => array_values(array_map(fn (CustomNode $node): array => [...$node->only(['id', 'type', 'name', 'is_active', 'created_at']), 'workspace' => $node->workspace?->only(['id', 'name'])], $page->items())), 'total' => $page->total()]);
    }

    /** Switch one off or on. */
    public function update(CatalogChangeRequest $request, CustomNode $node): JsonResponse
    {
        return ApiResponse::success($this->catalog->change($request->admin(), $node, $request->changes(), 'catalog.custom_node.updated', $request->reasonGiven())->only(['id', 'type', 'is_active']));
    }
}
