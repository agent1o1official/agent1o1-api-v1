<?php

declare(strict_types=1);

namespace App\Http\Resources\Knowledge;

use App\Data\Knowledge\KnowledgeSearchResult;
use App\Models\Knowledge\KnowledgeSource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Show a chunk a search found, with the synced source that brought it in.
 *
 * @property KnowledgeSearchResult $resource
 */
final class KnowledgeSearchResultResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $result = $this->resource;

        return [
            'id' => $result->id,
            'collection' => $result->collection,
            'source' => $result->source,
            'url' => $result->url,
            'private' => $result->private,
            'knowledge_source_id' => $result->knowledgeSourceId,
            'external_id' => $result->externalId,
            'text' => $result->text,
            'score' => round($result->score, 4),
            'knowledge_source' => $result->knowledgeSource instanceof KnowledgeSource
                ? ['id' => $result->knowledgeSource->id, 'name' => $result->knowledgeSource->name, 'type' => $result->knowledgeSource->type->value]
                : null,
        ];
    }
}
