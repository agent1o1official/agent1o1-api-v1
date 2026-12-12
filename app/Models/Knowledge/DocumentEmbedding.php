<?php

declare(strict_types=1);

namespace App\Models\Knowledge;

use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Override;

/**
 * One chunk of a knowledge base document, with its embedding for search.
 *
 * A chunk with no owner is shared with the workspace; one with an owner is
 * that member's own. Collections starting with "artifacts:" hold agents'
 * exported files and are kept out of the knowledge base screens.
 *
 * @property list<float> $embedding
 * @property ?array<string, mixed> $metadata
 */
#[Fillable(['workspace_id', 'owner_id', 'collection', 'knowledge_source_id', 'external_id', 'source', 'chunk_index', 'chunk_text', 'embedding', 'metadata', 'ingest_revision'])]
class DocumentEmbedding extends Model
{
    use HasUuids;

    public const string ARTIFACT_COLLECTION_PREFIX = 'artifacts:';

    /**
     * The model's default values for attributes.
     *
     * @var array<string, mixed>
     */
    #[Override]
    protected $attributes = [
        'owner_id' => null,
        'collection' => 'default',
        'knowledge_source_id' => null,
        'external_id' => null,
        'source' => null,
        'chunk_index' => 0,
        'metadata' => null,
        'ingest_revision' => null,
    ];

    /**
     * Get the workspace.
     *
     * @return BelongsTo<Workspace, $this>
     */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /**
     * Get the synced source it came from, if any.
     *
     * @return BelongsTo<KnowledgeSource, $this>
     */
    public function knowledgeSource(): BelongsTo
    {
        return $this->belongsTo(KnowledgeSource::class);
    }

    /**
     * Keep the chunks shared with the workspace.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function shared(Builder $query): void
    {
        $query->whereNull('owner_id');
    }

    /**
     * Keep the chunks a member can see: the shared ones and their own.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function visibleTo(Builder $query, User $user): void
    {
        $query->where(fn (Builder $visible): Builder => $visible->whereNull('owner_id')->orWhere('owner_id', $user->id));
    }

    /**
     * Leave out the collections that hold agents' exported files.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function excludingArtifactCollections(Builder $query): void
    {
        $query->where('collection', 'not like', self::ARTIFACT_COLLECTION_PREFIX.'%');
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'chunk_index' => 'integer',
            'ingest_revision' => 'integer',
            'embedding' => 'array',
            'metadata' => 'array',
        ];
    }
}
