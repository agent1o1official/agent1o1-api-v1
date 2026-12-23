<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Knowledge;

use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Knowledge\SearchKnowledgeRequest;
use App\Http\Resources\Knowledge\KnowledgeSearchResultResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use App\Services\Knowledge\KnowledgeBase;
use App\Services\Knowledge\KnowledgeSearchResults;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Search the knowledge base the member can see. */
final class KnowledgeSearchController extends Controller
{
    /** Find the best chunks for a query, each with the synced source that brought it in. */
    public function __invoke(SearchKnowledgeRequest $request, Workspace $workspace, #[CurrentUser] User $user, KnowledgeBase $knowledgeBase, KnowledgeSearchResults $searchResults): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AgentView]);

        $results = $knowledgeBase->search(
            $workspace,
            $request->string('query')->toString(),
            $request->filled('collection') ? $request->string('collection')->toString() : null,
            $request->integer('limit', KnowledgeBase::DEFAULT_TOP_N),
            $user,
            excludeArtifactCollections: true,
        );

        return ApiResponse::success(['results' => KnowledgeSearchResultResource::collection($searchResults->withSources($results))]);
    }
}
