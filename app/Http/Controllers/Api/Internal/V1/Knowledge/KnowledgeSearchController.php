<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Knowledge;

use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Knowledge\SearchKnowledgeRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Knowledge\KnowledgeSource;
use App\Models\Workspaces\Workspace;
use App\Services\Knowledge\KnowledgeBase;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Search the knowledge base the member can see. */
final class KnowledgeSearchController extends Controller
{
    /** Find the best chunks for a query, each with the synced source that brought it in. */
    public function __invoke(SearchKnowledgeRequest $request, Workspace $workspace, #[CurrentUser] User $user, KnowledgeBase $knowledgeBase): JsonResponse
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

        $sources = KnowledgeSource::query()->findMany($results->pluck('knowledge_source_id')->filter()->unique())->keyBy('id');

        return ApiResponse::success(['results' => $results->map(function (array $result) use ($sources): array {
            $source = $sources->get($result['knowledge_source_id'] ?? '');

            return [
                ...$result,
                'knowledge_source' => $source === null ? null : ['id' => $source->id, 'name' => $source->name, 'type' => $source->type->value],
                'score' => round($result['score'], 4),
            ];
        })]);
    }
}
