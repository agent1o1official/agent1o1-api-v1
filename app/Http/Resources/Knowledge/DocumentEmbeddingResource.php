<?php

declare(strict_types=1);

namespace App\Http\Resources\Knowledge;

use App\Models\Knowledge\DocumentEmbedding;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Show one knowledge base chunk; its embedding is left out, and only its size is shown.
 *
 * @mixin DocumentEmbedding
 */
final class DocumentEmbeddingResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'collection' => $this->collection,
            'private' => $this->owner_id !== null,
            'knowledge_source_id' => $this->knowledge_source_id,
            'external_id' => $this->external_id,
            'source' => $this->source,
            'chunk_text' => $this->chunk_text,
            'dimensions' => count($this->embedding),
            'metadata' => $this->metadata,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
