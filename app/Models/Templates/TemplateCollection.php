<?php

declare(strict_types=1);

namespace App\Models\Templates;

use App\Models\Workspaces\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Override;

/**
 * A pack of templates used together, such as everything for a sales team; a workspace's own, or the platform's.
 *
 * @property ?CarbonImmutable $hidden_at when super admins hid a platform collection from everyone
 * @property-read Workspace|null $workspace
 */
#[Fillable(['workspace_id', 'name', 'slug', 'description', 'category', 'icon', 'color', 'created_by', 'hidden_at'])]
class TemplateCollection extends Model
{
    use HasUuids;

    /**
     * The model's default values for attributes.
     *
     * @var array<string, mixed>
     */
    #[Override]
    protected $attributes = ['hidden_at' => null];

    /** Determine whether a workspace can see and use it. */
    public function isVisibleTo(Workspace $workspace): bool
    {
        return $this->workspace_id === null ? $this->hidden_at === null : $this->workspace_id === $workspace->id;
    }

    /**
     * Get its items in order.
     *
     * @return HasMany<TemplateCollectionItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(TemplateCollectionItem::class, 'collection_id')->orderBy('position');
    }

    /**
     * Keep the collections a workspace sees.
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
        return ['hidden_at' => 'datetime'];
    }
}
