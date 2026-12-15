<?php

declare(strict_types=1);

namespace App\Services\Knowledge;

use App\Contracts\Auth\PersonalDataSource;
use App\Models\Auth\User;
use App\Models\Knowledge\DocumentEmbedding;

/** A person's private knowledge: the notes and documents only they see. */
final class KnowledgePersonalData implements PersonalDataSource
{
    /** Get it. */
    public function personalData(User $user): array
    {
        return [
            'content/private_knowledge' => DocumentEmbedding::query()->where('owner_id', $user->id)->orderBy('source')->orderBy('chunk_index')->get()->map(fn (DocumentEmbedding $chunk): array => ['workspace_id' => $chunk->workspace_id, 'collection' => $chunk->collection, 'source' => $chunk->source, 'text' => $chunk->chunk_text])->all(),
        ];
    }
}
