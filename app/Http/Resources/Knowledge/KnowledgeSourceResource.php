<?php

declare(strict_types=1);

namespace App\Http\Resources\Knowledge;

use App\Models\Knowledge\KnowledgeSource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Show a synced knowledge source and where its last sync stands.
 *
 * @mixin KnowledgeSource
 */
final class KnowledgeSourceResource extends JsonResource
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
            'type' => $this->type->value,
            'name' => $this->name,
            'collection' => $this->collection,
            'private' => $this->isPrivate(),
            'config' => $this->config,
            'credential_id' => $this->connector_credential_id,
            'account' => $this->credential?->name,
            'status' => $this->status->value,
            'last_error' => $this->last_error,
            'last_synced_at' => $this->last_synced_at,
            'documents_count' => $this->documents_count,
            'chunks_count' => $this->chunks_count,
            'created_at' => $this->created_at,
        ];
    }
}
