<?php

declare(strict_types=1);

namespace App\Models\Templates;

use App\Concerns\TracksAdminEdits;
use App\Enums\Templates\TemplateType;
use App\Models\Workspaces\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Override;

/**
 * A starting point for a Playbook, an agent or a page: a workspace's own, or, with no workspace, the platform's, which every workspace sees.
 *
 * Its content never names a connected account; making something from it
 * leaves accounts to be picked.
 *
 * @property TemplateType $type
 * @property array<string, mixed> $content
 * @property bool $is_featured
 * @property int $sort_order
 * @property int $usage_count
 * @property ?CarbonImmutable $hidden_at when super admins hid a platform template from everyone
 * @property-read ?Workspace $workspace
 */
#[Fillable(['workspace_id', 'type', 'name', 'slug', 'description', 'category', 'icon', 'color', 'content', 'source_type', 'source_id', 'is_featured', 'sort_order', 'created_by', 'hidden_at'])]
class Template extends Model
{
    use HasUuids, SoftDeletes, TracksAdminEdits;

    /** @var array<string, mixed> */
    #[Override]
    protected $attributes = ['is_featured' => false, 'sort_order' => 0, 'usage_count' => 0, 'hidden_at' => null];

    /** Determine whether a workspace can see and use it. */
    public function isVisibleTo(Workspace $workspace): bool
    {
        return $this->workspace_id === null ? $this->hidden_at === null : $this->workspace_id === $workspace->id;
    }

    /**
     * Get the workspace that owns it, when it isn't the platform's.
     *
     * @return BelongsTo<Workspace, $this>
     */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /**
     * Keep the templates a workspace sees: its own and the platform's.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function visibleTo(Builder $query, Workspace $workspace): void
    {
        $query->where(fn (Builder $query): Builder => $query->where('workspace_id', $workspace->id)->orWhere(fn (Builder $platform): Builder => $platform->whereNull('workspace_id')->whereNull('hidden_at')));
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => TemplateType::class,
            'content' => 'array',
            'is_featured' => 'boolean',
            'sort_order' => 'integer',
            'usage_count' => 'integer',
            'hidden_at' => 'datetime',
        ];
    }
}
