<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Knowledge;

use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Knowledge\DocumentEmbedding;
use App\Models\Workspaces\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use stdClass;

/** List and remove knowledge base collections. */
final class KnowledgeCollectionController extends Controller
{
    /** List the collections the member can see, shared and private apart, with their chunk counts. */
    public function index(Workspace $workspace, #[CurrentUser] User $user): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AgentView]);

        $collections = DocumentEmbedding::query()
            ->visibleTo($user)
            ->excludingArtifactCollections()
            ->where('workspace_id', $workspace->id)
            ->toBase()
            ->selectRaw('collection, case when owner_id is null then 0 else 1 end as is_private, count(*) as chunks_count')
            ->groupBy('collection', 'is_private')
            ->orderBy('collection')
            ->get()
            ->map(fn (stdClass $row): array => [
                'collection' => $row->collection,
                'private' => (bool) $row->is_private,
                'chunks_count' => is_numeric($row->chunks_count) ? (int) $row->chunks_count : 0,
            ]);

        return ApiResponse::success(['collections' => $collections]);
    }

    /** Remove a collection: the member's own chunks in it when private, else the shared ones. */
    public function destroy(Request $request, Workspace $workspace, string $collection, #[CurrentUser] User $user): JsonResponse
    {
        $private = $request->boolean('private');
        Gate::authorize('perform', [$workspace, $private ? Permission::AgentView : Permission::AgentManage]);

        $deleted = DocumentEmbedding::query()
            ->where('workspace_id', $workspace->id)
            ->where('collection', $collection)
            ->when($private, fn (Builder $query): Builder => $query->where('owner_id', $user->id), fn (Builder $query): Builder => $query->shared())
            ->delete();

        abort_if($deleted === 0, 404);

        return ApiResponse::success(['deleted_count' => $deleted], 'Collection deleted.');
    }
}
