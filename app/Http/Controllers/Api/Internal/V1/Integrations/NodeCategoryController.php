<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Integrations;

use App\Http\Controllers\Controller;
use App\Http\Resources\Integrations\NodeCategoryResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Integrations\NodeCategory;
use App\Services\Integrations\Registry\NodeCatalog;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Show the node categories, with whether the user pinned each. */
final class NodeCategoryController extends Controller
{
    /** List the categories and how many listed nodes each has, optionally with the nodes. */
    public function index(Request $request, #[CurrentUser] User $user, NodeCatalog $catalog): JsonResponse
    {
        $nodes = $catalog->byCategory();

        $categories = NodeCategory::query()
            ->withExists(['pinnedByUsers as is_pinned' => fn (Builder $query): Builder => $query->whereKey($user->id)])
            ->orderBy('sort_order')
            ->get()
            ->map(fn (NodeCategory $category): array => [
                ...NodeCategoryResource::make($category)->resolve(),
                'nodes_count' => $nodes->get($category->slug)?->where('listed', true)->count() ?? 0,
                ...$request->boolean('include_nodes') ? ['nodes' => $nodes->get($category->slug)?->values() ?? []] : [],
            ]);

        return ApiResponse::success(['categories' => $categories]);
    }

    /** Show one category with its nodes. */
    public function show(NodeCategory $nodeCategory, #[CurrentUser] User $user, NodeCatalog $catalog): JsonResponse
    {
        $nodeCategory->loadExists(['pinnedByUsers as is_pinned' => fn (Builder $query): Builder => $query->whereKey($user->id)]);
        $nodes = $catalog->inCategory($nodeCategory->slug);

        return ApiResponse::success([
            'category' => NodeCategoryResource::make($nodeCategory),
            'nodes' => $nodes,
            'nodes_count' => $nodes->where('listed', true)->count(),
        ]);
    }
}
