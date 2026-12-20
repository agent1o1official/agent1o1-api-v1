<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Integrations;

use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Resources\Integrations\CustomNodeResource;
use App\Http\Responses\ApiResponse;
use App\Models\Integrations\CustomNode;
use App\Models\Workspaces\Workspace;
use App\Services\Integrations\Registry\NodeCatalog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** List the nodes a workspace can place: the built-in ones, then its own. */
final class NodeController extends Controller
{
    /** List them, optionally of one category or matching a search. */
    public function index(Request $request, Workspace $workspace, NodeCatalog $catalog): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::NodeView]);

        $category = $request->string('category')->toString();
        $search = $request->string('search')->toString();

        $custom = CustomNode::query()
            ->whereBelongsTo($workspace)
            ->with('category')
            ->where('is_active', true)
            ->when($category !== '', fn (Builder $query): Builder => $query->whereRelation('category', 'slug', $category))
            ->when($search !== '', fn (Builder $query): Builder => $query->where(fn (Builder $query): Builder => $query
                ->whereLike('name', '%'.addcslashes($search, '\\%_').'%')
                ->orWhereLike('type', '%'.addcslashes($search, '\\%_').'%')
                ->orWhereLike('description', '%'.addcslashes($search, '\\%_').'%')))
            ->get();

        return ApiResponse::success([
            'nodes' => $catalog->entries($category, $search)->concat(CustomNodeResource::collection($custom)->resolve())->values(),
        ]);
    }
}
