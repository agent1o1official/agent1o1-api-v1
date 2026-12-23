<?php

declare(strict_types=1);

namespace App\Services\Knowledge;

use App\Data\Ai\AiCallRequest;
use App\Data\Knowledge\FileReader;
use App\Enums\Workspaces\Permission;
use App\Models\Artifacts\Artifact;
use App\Models\Auth\User;
use App\Models\Knowledge\DocumentEmbedding;
use App\Models\Workspaces\Workspace;
use App\Services\Ai\Calls\AiCalls;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Laravel\Ai\Embeddings;
use RuntimeException;

/**
 * A workspace's knowledge base: text split into chunks, embedded, and searched by meaning and by keyword.
 *
 * Embedding runs on the platform's embeddings provider, or the workspace's
 * key for it, through the AI call wrapper. Ingesting is charged as one call;
 * the query embedding of a search is not charged.
 */
final readonly class KnowledgeBase
{
    public const int DEFAULT_TOP_N = 5;

    public const float MIN_SEMANTIC_SCORE = 0.25;

    public const int MAX_DOCUMENT_CHARACTERS = 60000;

    private const float KEYWORD_WEIGHT = 0.4;

    private const float PHRASE_WEIGHT = 0.1;

    private const int CHUNK_CHARACTERS = 1000;

    private const int EMBED_BATCH = 64;

    private const array STOP_WORDS = [
        'a', 'an', 'and', 'are', 'as', 'at', 'be', 'by', 'do', 'does', 'for', 'from', 'how', 'in', 'is', 'it',
        'me', 'my', 'of', 'on', 'or', 'our', 'that', 'the', 'this', 'to', 'was', 'we', 'what', 'when', 'where',
        'which', 'who', 'why', 'with', 'you', 'your',
    ];

    public function __construct(
        private AiCalls $calls,
    ) {}

    /**
     * Split text into chunks, embed them and store them.
     *
     * With replaceSource the document's earlier chunks are removed first. With
     * a revision, an older ingest of the same document that finishes late is
     * dropped instead of overwriting a newer one.
     *
     * @param  ?array<string, mixed>  $metadata
     *
     * @return Collection<int, DocumentEmbedding>
     */
    public function ingest(
        Workspace $workspace,
        string $text,
        ?string $source = null,
        string $collection = 'default',
        ?array $metadata = null,
        ?string $ownerId = null,
        ?string $knowledgeSourceId = null,
        ?string $externalId = null,
        bool $replaceSource = false,
        ?int $revision = null,
    ): Collection {
        $source = $source === null ? null : mb_substr(self::storable($source), 0, 255);
        $chunks = $this->chunk(self::storable($text));

        if ($chunks === []) {
            return new Collection;
        }

        $vectors = $this->embed($workspace, $ownerId, $chunks, charge: true, reason: $source === null ? 'Knowledge ingestion' : 'Knowledge ingestion ('.Str::limit($source, 200).')');

        $store = function () use ($workspace, $chunks, $vectors, $source, $collection, $metadata, $ownerId, $knowledgeSourceId, $externalId, $replaceSource, $revision): Collection {
            if ($replaceSource && $source !== null) {
                if ($revision !== null && $this->ofDocument($workspace, $source, $collection, $ownerId)->where('ingest_revision', '>', $revision)->exists()) {
                    return new Collection;
                }

                $this->deleteDocument($workspace, $source, $collection, $ownerId);
            }

            return new Collection($chunks)->map(fn (string $chunk, int $index): DocumentEmbedding => DocumentEmbedding::query()->create([
                'workspace_id' => $workspace->id,
                'owner_id' => $ownerId,
                'collection' => $collection,
                'knowledge_source_id' => $knowledgeSourceId,
                'external_id' => $externalId,
                'source' => $source,
                'chunk_index' => $index,
                'chunk_text' => $chunk,
                'embedding' => $vectors[$index],
                'metadata' => $metadata,
                'ingest_revision' => $revision,
            ]));
        };

        if ($revision === null || $source === null || ! $replaceSource) {
            return DB::transaction($store);
        }

        /** @var Collection<int, DocumentEmbedding> */
        return Cache::lock('knowledge-ingest:'.hash('sha256', "{$workspace->id}|{$collection}|{$ownerId}|{$source}"), 120)
            ->block(60, fn (): Collection => DB::transaction($store));
    }

    /**
     * Make text safe to store and queue: PostgreSQL refuses NUL bytes, and a job payload refuses invalid UTF-8.
     */
    public static function storable(string $text): string
    {
        return str_replace("\0", '', mb_scrub($text, 'UTF-8'));
    }

    /**
     * Find the chunks that best answer a query, by meaning and by its words.
     *
     * Without a viewer only shared chunks are searched; with one, their own
     * too, or only theirs when includeShared is off. The text of agents' files is
     * left out unless a reader says who is asking.
     *
     * @param  string|list<string>|null  $collection
     *
     * @return Collection<int, array{id: string, collection: string, source: ?string, url: mixed, private: bool, knowledge_source_id: ?string, external_id: ?string, text: string, score: float}>
     */
    public function search(Workspace $workspace, string $query, string|array|null $collection = null, int $topN = self::DEFAULT_TOP_N, ?User $viewer = null, bool $includeShared = true, bool $excludeArtifactCollections = false, ?FileReader $reader = null): Collection
    {
        $queryVector = $this->embed($workspace, $viewer?->id, [$query], charge: false)[0] ?? [];
        $terms = $this->terms($query);
        $patterns = array_map($this->termPattern(...), $terms);
        $phrase = count($terms) > 1 ? mb_strtolower(trim($query, " \t\n\r\0\x0B.?!,;:")) : null;
        $best = [];
        $mismatched = 0;

        $chunks = $this->keepOpenFiles($this->visible($this->scopedTo($workspace, $collection), $viewer, $includeShared), $workspace, $excludeArtifactCollections ? null : $reader)
            ->select(['id', 'owner_id', 'collection', 'source', 'knowledge_source_id', 'external_id', 'chunk_text', 'embedding', 'metadata'])
            ->lazyById(500);

        foreach ($chunks as $chunk) {
            $vector = $chunk->embedding;

            if ($queryVector !== [] && $vector !== [] && count($vector) !== count($queryVector)) {
                $mismatched++;
            }

            $semantic = $this->cosineSimilarity($queryVector, $vector);
            $keyword = $this->keywordCoverage($patterns, $chunk->chunk_text);

            if ($semantic < self::MIN_SEMANTIC_SCORE && $keyword === 0.0) {
                continue;
            }

            $best[] = [
                'id' => $chunk->id,
                'collection' => $chunk->collection,
                'source' => $chunk->source,
                'url' => $chunk->metadata['url'] ?? null,
                'private' => $chunk->owner_id !== null,
                'knowledge_source_id' => $chunk->knowledge_source_id,
                'external_id' => $chunk->external_id,
                'text' => $chunk->chunk_text,
                'score' => $semantic + self::KEYWORD_WEIGHT * $keyword + ($phrase !== null && str_contains(mb_strtolower($chunk->chunk_text), $phrase) ? self::PHRASE_WEIGHT : 0.0),
            ];

            if (count($best) > $topN) {
                $best = $this->rank($best);
                array_pop($best);
            }
        }

        if ($mismatched > 0) {
            Log::warning('Knowledge search skipped meaning for chunks with mismatched embedding sizes.', ['workspace_id' => $workspace->id, 'chunks' => $mismatched, 'query_dimensions' => count($queryVector)]);
        }

        return new Collection($this->rank($best));
    }

    /**
     * Read one document back as text, cut off at MAX_DOCUMENT_CHARACTERS; null when there is none.
     *
     * Documents sharing a title, such as a member's private copy beside the shared one, or two emails with one subject, are
     * never joined: the first is read, shared before private, or the one the owner scope and id name.
     *
     * @param  string|list<string>|null  $collection
     */
    public function readDocument(Workspace $workspace, string $source, string|array|null $collection = null, ?User $viewer = null, bool $excludeArtifactCollections = false, ?bool $private = null, ?string $externalId = null, ?FileReader $reader = null): ?string
    {
        $rows = match (true) {
            $private === true && $viewer instanceof User => $this->visible($this->scopedTo($workspace, $collection), $viewer, includeShared: false),
            $private === true => $this->scopedTo($workspace, $collection)->whereRaw('1 = 0'),
            $private === false => $this->scopedTo($workspace, $collection)->shared(),
            default => $this->visible($this->scopedTo($workspace, $collection), $viewer),
        };

        $rows = $this->keepOpenFiles($rows, $workspace, $excludeArtifactCollections ? null : $reader)
            ->when($externalId !== null, fn (Builder $builder): Builder => $builder->where('external_id', $externalId))
            ->where('source', $source)
            ->orderBy('collection')
            ->orderByRaw('owner_id is not null')
            ->orderBy('owner_id')
            // Agents' files sharing a name are told apart by their group id; the newest work is read.
            ->orderByRaw('case when collection like ? then external_id end desc', [DocumentEmbedding::ARTIFACT_COLLECTION_PREFIX.'%'])
            ->orderBy('external_id')
            ->orderBy('chunk_index')
            ->orderBy('id')
            ->select(['collection', 'owner_id', 'external_id', 'chunk_text'])
            ->cursor();

        $parts = [];
        $length = 0;
        $document = null;

        foreach ($rows as $row) {
            $key = [$row->collection, $row->owner_id, $row->external_id];
            $document ??= $key;

            if ($key !== $document) {
                break;
            }

            $parts[] = $row->chunk_text;
            $length += mb_strlen($row->chunk_text) + 2;

            if ($length > self::MAX_DOCUMENT_CHARACTERS) {
                return mb_substr(implode("\n\n", $parts), 0, self::MAX_DOCUMENT_CHARACTERS)."\n\n[Document truncated after ".number_format(self::MAX_DOCUMENT_CHARACTERS).' characters.]';
            }
        }

        return $parts === [] ? null : implode("\n\n", $parts);
    }

    /**
     * Remove a document's chunks: a member's own with an owner, else the shared ones.
     *
     * @param  string|list<string>|null  $collection
     */
    public function deleteDocument(Workspace $workspace, string $source, string|array|null $collection = null, ?string $ownerId = null): int
    {
        $deleted = $this->ofDocument($workspace, $source, $collection, $ownerId)->delete();

        return is_int($deleted) ? $deleted : 0;
    }

    /**
     * Split text into chunks of about CHUNK_CHARACTERS, on paragraphs, then sentences.
     *
     * @return list<string>
     */
    public function chunk(string $text): array
    {
        $chunks = [];
        $current = '';

        foreach ($this->paragraphs($text) as $paragraph) {
            if ($current !== '' && mb_strlen($current) + mb_strlen($paragraph) + 2 > self::CHUNK_CHARACTERS) {
                $chunks[] = $current;
                $current = '';
            }

            $current = $current === '' ? $paragraph : "{$current}\n\n{$paragraph}";
        }

        if (trim($current) !== '') {
            $chunks[] = $current;
        }

        return $chunks;
    }

    /**
     * Embed texts in batches as one AI call.
     *
     * @param  list<string>  $texts
     *
     * @return list<list<float>>
     */
    private function embed(Workspace $workspace, ?string $userId, array $texts, bool $charge, ?string $reason = null): array
    {
        $outcome = $this->calls->run(
            new AiCallRequest($workspace, 'knowledge', userId: $userId, provider: config()->string('ai.default_for_embeddings'), reason: $reason, charge: $charge),
            function (array $providers) use ($texts): array {
                $vectors = [];

                foreach (array_chunk($texts, self::EMBED_BATCH) as $batch) {
                    $response = Embeddings::for($batch)->generate((string) array_key_first($providers));

                    if (count($response->embeddings) !== count($batch)) {
                        throw new RuntimeException(sprintf('The embeddings provider returned %d vectors for %d chunks.', count($response->embeddings), count($batch)));
                    }

                    foreach ($response->embeddings as $vector) {
                        $vectors[] = array_values(array_map(floatval(...), $vector));
                    }
                }

                return $vectors;
            },
        );

        return $outcome->result;
    }

    /**
     * Get a document's chunks: a member's own with an owner, else the shared ones.
     *
     * @param  string|list<string>|null  $collection
     *
     * @return Builder<DocumentEmbedding>
     */
    private function ofDocument(Workspace $workspace, string $source, string|array|null $collection, ?string $ownerId): Builder
    {
        return $this->scopedTo($workspace, $collection)
            ->where('source', $source)
            ->when($ownerId !== null, fn (Builder $builder): Builder => $builder->where('owner_id', $ownerId), fn (Builder $builder): Builder => $builder->shared());
    }

    /**
     * Keep the chunks a viewer may see.
     *
     * @param  Builder<DocumentEmbedding>  $query
     *
     * @return Builder<DocumentEmbedding>
     */
    private function visible(Builder $query, ?User $viewer, bool $includeShared = true): Builder
    {
        return match (true) {
            ! $viewer instanceof User => $query->shared(),
            $includeShared => $query->visibleTo($viewer),
            default => $query->where('owner_id', $viewer->id),
        };
    }

    /**
     * Keep the chunks of agents' files only when the reader may have them; without a reader, none.
     *
     * @param  Builder<DocumentEmbedding>  $query
     *
     * @return Builder<DocumentEmbedding>
     */
    private function keepOpenFiles(Builder $query, Workspace $workspace, ?FileReader $reader): Builder
    {
        if (! $reader instanceof FileReader) {
            return $query->excludingArtifactCollections();
        }

        $user = $reader->user instanceof User && $workspace->allows($reader->user, Permission::ArtifactView) ? $reader->user : null;
        $canManage = $user instanceof User && $workspace->allows($user, Permission::ArtifactManage);

        $groups = Artifact::query()
            ->where('artifacts.workspace_id', $workspace->id)
            ->whereNotNull('artifacts.metadata->session_id')
            ->unless($canManage, fn (Builder $files): Builder => $files->where(fn (Builder $open): Builder => $open
                ->where('artifacts.metadata->session_id', $reader->sessionId)
                ->when($user, fn (Builder $either, User $member): Builder => $either->orWhere(fn (Builder $mine): Builder => $mine->accessibleBy($member, false)))))
            ->distinct()
            ->pluck('group_id')
            ->all();

        return $query->where(fn (Builder $chunks): Builder => $chunks
            ->where('collection', 'not like', DocumentEmbedding::ARTIFACT_COLLECTION_PREFIX.'%')
            ->orWhereIn('metadata->group_id', $groups));
    }

    /**
     * Get whole documents of some collections, oldest first, as many as fit; one that doesn't is left out rather than cut.
     *
     * @param  list<string>  $collections
     *
     * @return list<array{source: string, text: string}>
     */
    public function wholeDocuments(Workspace $workspace, array $collections, int $maxCharacters): array
    {
        $documents = [];
        $sources = $this->keepOpenFiles($this->visible($this->scopedTo($workspace, $collections), null), $workspace, null)->whereNotNull('source')
            ->selectRaw('collection, source, min(created_at) as first_at, sum(length(chunk_text)) as characters')
            ->groupBy('collection', 'source')->oldest('first_at')->orderBy('source')->toBase()->get();

        foreach ($sources as $row) {
            $size = Cast::int($row->characters ?? 0);

            if ($size > $maxCharacters) {
                continue;
            }

            $source = Cast::string($row->source ?? '');
            $text = $this->readDocument($workspace, $source, Cast::string($row->collection ?? ''));

            if ($text !== null) {
                $documents[] = ['source' => $source, 'text' => $text];
                $maxCharacters -= $size;
            }
        }

        return $documents;
    }

    /**
     * Get a workspace's chunks, in some collections.
     *
     * @param  string|list<string>|null  $collection
     *
     * @return Builder<DocumentEmbedding>
     */
    private function scopedTo(Workspace $workspace, string|array|null $collection): Builder
    {
        return DocumentEmbedding::query()
            ->where('workspace_id', $workspace->id)
            ->when($collection !== null, fn (Builder $builder): Builder => is_array($collection) ? $builder->whereIn('collection', $collection) : $builder->where('collection', $collection));
    }

    /**
     * Sort results best first.
     *
     * @template TResult of array{score: float}
     *
     * @param  list<TResult>  $results
     *
     * @return list<TResult>
     */
    private function rank(array $results): array
    {
        usort($results, fn (array $a, array $b): int => $b['score'] <=> $a['score']);

        return $results;
    }

    /**
     * Split text into paragraphs no longer than a chunk.
     *
     * @return list<string>
     */
    private function paragraphs(string $text): array
    {
        $paragraphs = [];

        foreach (preg_split('/\n\s*\n/', trim($text)) ?: [] as $paragraph) {
            $paragraph = trim($paragraph);

            if ($paragraph === '') {
                continue;
            }

            $paragraphs = mb_strlen($paragraph) <= self::CHUNK_CHARACTERS ? [...$paragraphs, $paragraph] : [...$paragraphs, ...$this->splitLongParagraph($paragraph)];
        }

        return $paragraphs;
    }

    /**
     * Split a long paragraph on sentences, and a long sentence by length.
     *
     * @return list<string>
     */
    private function splitLongParagraph(string $paragraph): array
    {
        $pieces = [];
        $current = '';

        foreach (preg_split('/(?<=[.!?])\s+/', $paragraph) ?: [] as $sentence) {
            foreach (mb_str_split($sentence, self::CHUNK_CHARACTERS) as $piece) {
                if ($current !== '' && mb_strlen($current) + mb_strlen($piece) + 1 > self::CHUNK_CHARACTERS) {
                    $pieces[] = $current;
                    $current = '';
                }

                $current = $current === '' ? $piece : "{$current} {$piece}";
            }
        }

        if (trim($current) !== '') {
            $pieces[] = $current;
        }

        return $pieces;
    }

    /**
     * Get a query's meaningful words.
     *
     * @return list<string>
     */
    private function terms(string $query): array
    {
        $words = preg_split('/[^\p{L}\p{N}_-]+/u', mb_strtolower($query), flags: PREG_SPLIT_NO_EMPTY) ?: [];

        return array_values(array_unique(array_filter($words, fn (string $word): bool => mb_strlen($word) > 1 && ! in_array($word, self::STOP_WORDS, true))));
    }

    /** Match a word on its own, not inside a longer one. */
    private function termPattern(string $term): string
    {
        return '/(?<![\p{L}\p{N}_-])'.preg_quote($term, '/').'(?![\p{L}\p{N}_-])/u';
    }

    /**
     * Get the share of a query's words a text contains.
     *
     * @param  list<string>  $patterns
     */
    private function keywordCoverage(array $patterns, string $text): float
    {
        if ($patterns === []) {
            return 0.0;
        }

        $haystack = mb_strtolower($text);

        return count(array_filter($patterns, fn (string $pattern): bool => preg_match($pattern, $haystack) === 1)) / count($patterns);
    }

    /**
     * Measure how alike two embeddings are, from -1 to 1; 0 when they can't be compared.
     *
     * @param  list<float>  $a
     * @param  list<float>  $b
     */
    private function cosineSimilarity(array $a, array $b): float
    {
        if ($a === [] || $b === [] || count($a) !== count($b)) {
            return 0.0;
        }

        $dot = 0.0;
        $normA = 0.0;
        $normB = 0.0;

        foreach ($a as $i => $value) {
            $dot += $value * $b[$i];
            $normA += $value ** 2;
            $normB += $b[$i] ** 2;
        }

        return $normA === 0.0 || $normB === 0.0 ? 0.0 : $dot / (sqrt($normA) * sqrt($normB));
    }
}
