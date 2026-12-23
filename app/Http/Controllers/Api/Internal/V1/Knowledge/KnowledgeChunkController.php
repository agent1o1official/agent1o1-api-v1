<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Knowledge;

use App\Actions\Knowledge\DeleteKnowledgeChunk;
use App\Actions\Knowledge\IngestKnowledge;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Knowledge\IngestKnowledgeRequest;
use App\Http\Resources\Knowledge\DocumentEmbeddingResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Knowledge\DocumentEmbedding;
use App\Models\Workspaces\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

/**
 * List, add and remove knowledge base chunks.
 *
 * Shared knowledge needs agent.manage to change; a member's own needs only agent.view.
 */
final class KnowledgeChunkController extends Controller
{
    /** List the chunks the member can see, by collection and document. */
    public function index(Request $request, Workspace $workspace, #[CurrentUser] User $user): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AgentView]);

        $chunks = DocumentEmbedding::query()
            ->visibleTo($user)
            ->excludingArtifactCollections()
            ->where('workspace_id', $workspace->id)
            ->when($request->has('private'), fn (Builder $query): Builder => $request->boolean('private') ? $query->whereNotNull('owner_id') : $query->whereNull('owner_id'))
            ->when($request->string('collection')->toString(), fn (Builder $query, string $collection): Builder => $query->where('collection', $collection))
            ->when($request->string('source')->toString(), fn (Builder $query, string $source): Builder => $query->where('source', $source))
            ->orderBy('collection')
            ->orderBy('source')
            ->orderBy('chunk_index')
            ->orderBy('id')
            ->paginate(min(max($request->integer('per_page', 20), 1), 100));

        return ApiResponse::paginated(DocumentEmbeddingResource::collection($chunks));
    }

    /** Add a document, or queue it when it is long. */
    public function store(IngestKnowledgeRequest $request, Workspace $workspace, #[CurrentUser] User $user, IngestKnowledge $ingest): JsonResponse
    {
        $private = $request->boolean('private');
        Gate::authorize('perform', [$workspace, $private ? Permission::AgentView : Permission::AgentManage]);

        $chunks = $ingest->handle(
            $workspace,
            $request->text(),
            $request->source(),
            $request->filled('collection') ? $request->string('collection')->toString() : ($private ? 'personal' : 'default'),
            $request->metadata(),
            $private ? $user->id : null,
        );

        if (! $chunks instanceof Collection) {
            return ApiResponse::success(['queued' => true], 'Knowledge ingestion queued.', 202);
        }

        return ApiResponse::created(['chunks_count' => $chunks->count(), 'chunks' => DocumentEmbeddingResource::collection($chunks)], 'Knowledge ingested.');
    }

    /** Remove one chunk. */
    public function destroy(Workspace $workspace, DocumentEmbedding $documentEmbedding, #[CurrentUser] User $user, DeleteKnowledgeChunk $delete): Response
    {
        abort_if($documentEmbedding->workspace_id !== $workspace->id, 404);

        if ($documentEmbedding->owner_id === null) {
            Gate::authorize('perform', [$workspace, Permission::AgentManage]);
        } else {
            abort_if($documentEmbedding->owner_id !== $user->id, 404);
        }

        $delete->handle($documentEmbedding);

        return ApiResponse::noContent();
    }
}
