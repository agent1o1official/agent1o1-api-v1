<?php

declare(strict_types=1);

namespace App\Services\Knowledge;

use App\Data\Knowledge\KnowledgeSearchResult;
use App\Models\Knowledge\KnowledgeSource;
use Illuminate\Support\Collection;

/** Say which synced source each result of a knowledge search came from. */
final readonly class KnowledgeSearchResults
{
    /**
     * Get the results with their sources.
     *
     * @param  Collection<int, array{id: string, collection: string, source: ?string, url: mixed, private: bool, knowledge_source_id: ?string, external_id: ?string, text: string, score: float}>  $results
     *
     * @return Collection<int, KnowledgeSearchResult>
     */
    public function withSources(Collection $results): Collection
    {
        $sources = KnowledgeSource::query()->findMany($results->pluck('knowledge_source_id')->filter()->unique())->keyBy('id');

        return $results->map(fn (array $result): KnowledgeSearchResult => new KnowledgeSearchResult(
            id: $result['id'],
            collection: $result['collection'],
            source: $result['source'],
            url: $result['url'],
            private: $result['private'],
            externalId: $result['external_id'],
            text: $result['text'],
            score: $result['score'],
            knowledgeSourceId: $result['knowledge_source_id'],
            knowledgeSource: $sources->get($result['knowledge_source_id'] ?? ''),
        ));
    }
}
