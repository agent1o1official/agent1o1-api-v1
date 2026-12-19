<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Knowledge;

use App\Http\Controllers\Api\Internal\V1\Knowledge\Concerns\AuthorizesKnowledgeSources;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Knowledge\DocumentEmbedding;
use App\Models\Knowledge\KnowledgeSource;
use App\Models\Workspaces\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;

/** List the documents a knowledge source has synced. */
final class KnowledgeSourceDocumentController extends Controller
{
    use AuthorizesKnowledgeSources;

    /** List the latest 500 documents, newest sync first. */
    public function index(Workspace $workspace, KnowledgeSource $knowledgeSource, #[CurrentUser] User $user): JsonResponse
    {
        $this->authorizeView($workspace, $knowledgeSource, $user);

        $documents = $knowledgeSource->chunks()
            ->orderBy('chunk_index')
            ->get(['external_id', 'source', 'metadata', 'created_at'])
            ->groupBy('external_id')
            ->map(fn (Collection $chunks, string $externalId): array => [
                'external_id' => $externalId,
                'title' => $chunks->first()?->source,
                'url' => $chunks->first()?->metadata['url'] ?? null,
                'chunks_count' => $chunks->count(),
                'synced_at' => $chunks->max(fn (DocumentEmbedding $chunk): mixed => $chunk->created_at),
            ])
            ->sortByDesc('synced_at')
            ->take(500)
            ->values();

        return ApiResponse::success(['documents' => $documents]);
    }
}
