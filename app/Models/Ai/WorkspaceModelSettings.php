<?php

declare(strict_types=1);

namespace App\Models\Ai;

use App\Models\Workspaces\Workspace;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Override;

/**
 * Which models a workspace offers its members, and its default; a workspace without one offers every model.
 *
 * @property ?list<string> $allowed_model_catalog_ids
 */
#[Fillable(['workspace_id', 'default_model_catalog_id', 'allowed_model_catalog_ids'])]
#[Table(name: 'workspace_model_settings')]
class WorkspaceModelSettings extends Model
{
    use HasUuids;

    /**
     * The model's default values for attributes.
     *
     * @var array<string, mixed>
     */
    #[Override]
    protected $attributes = [
        'default_model_catalog_id' => null,
        'allowed_model_catalog_ids' => null,
    ];

    /** Get a workspace's settings, or the defaults when it has none saved. */
    public static function forWorkspace(string $workspaceId): self
    {
        return self::query()->where('workspace_id', $workspaceId)->first() ?? new self(['workspace_id' => $workspaceId]);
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

    /** Determine whether the workspace offers a model. */
    public function allows(string $modelCatalogId): bool
    {
        return $this->allowed_model_catalog_ids === null || in_array($modelCatalogId, $this->allowed_model_catalog_ids, true);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['allowed_model_catalog_ids' => 'array'];
    }
}
