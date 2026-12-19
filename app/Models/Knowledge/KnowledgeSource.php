<?php

declare(strict_types=1);

namespace App\Models\Knowledge;

use App\Enums\Knowledge\KnowledgeSourceStatus;
use App\Enums\Knowledge\KnowledgeSourceType;
use App\Models\Integrations\ConnectorCredential;
use App\Models\Workspaces\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Override;

/**
 * A web page or connected app the knowledge base keeps in sync; its documents are stored as chunks tagged with it.
 *
 * A source with an owner is that member's own; its chunks are private to them.
 * Removing a source removes its chunks.
 *
 * @property KnowledgeSourceType $type
 * @property KnowledgeSourceStatus $status
 * @property array<string, mixed> $config
 * @property ?CarbonImmutable $last_synced_at
 * @property-read Workspace $workspace
 * @property-read ?ConnectorCredential $credential
 */
#[Fillable(['workspace_id', 'owner_id', 'created_by', 'collection', 'type', 'name', 'connector_credential_id', 'config', 'status', 'last_error', 'sync_cursor', 'last_synced_at', 'documents_count', 'chunks_count'])]
class KnowledgeSource extends Model
{
    use HasUuids;

    /**
     * The model's default values for attributes.
     *
     * @var array<string, mixed>
     */
    #[Override]
    protected $attributes = [
        'owner_id' => null,
        'connector_credential_id' => null,
        'config' => '[]',
        'status' => 'pending',
        'last_error' => null,
        'sync_cursor' => null,
        'last_synced_at' => null,
        'documents_count' => 0,
        'chunks_count' => 0,
    ];

    /** Remove its chunks with it. */
    #[Override]
    protected static function booted(): void
    {
        static::deleting(function (self $source): void {
            $source->chunks()->delete();
        });
    }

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
     * Get the connected account it reads through.
     *
     * @return BelongsTo<ConnectorCredential, $this>
     */
    public function credential(): BelongsTo
    {
        return $this->belongsTo(ConnectorCredential::class, 'connector_credential_id');
    }

    /**
     * Get the chunks of its documents.
     *
     * @return HasMany<DocumentEmbedding, $this>
     */
    public function chunks(): HasMany
    {
        return $this->hasMany(DocumentEmbedding::class);
    }

    /** Determine whether it is a member's own. */
    public function isPrivate(): bool
    {
        return $this->owner_id !== null;
    }

    /** Count its documents and chunks again. */
    public function refreshCounts(): void
    {
        $this->forceFill([
            'documents_count' => $this->chunks()->distinct()->count('external_id'),
            'chunks_count' => $this->chunks()->count(),
        ])->save();
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => KnowledgeSourceType::class,
            'status' => KnowledgeSourceStatus::class,
            'config' => 'array',
            'last_synced_at' => 'datetime',
            'documents_count' => 'integer',
            'chunks_count' => 'integer',
        ];
    }
}
