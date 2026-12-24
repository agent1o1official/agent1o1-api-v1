<?php

declare(strict_types=1);

namespace App\Models\Integrations;

use App\Concerns\TracksAdminEdits;
use App\Enums\Integrations\NodeCategoryKind;
use App\Models\Auth\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Override;

/**
 * A group nodes are listed under in the builder: a built-in one, or one app's.
 *
 * People pin the apps they use, so "Your apps" follows their account.
 *
 * @property NodeCategoryKind $kind
 */
#[Fillable(['slug', 'name', 'description', 'kind', 'icon', 'color', 'status', 'status_note', 'sort_order', 'functions', 'vendor'])]
class NodeCategory extends Model
{
    use HasUuids, TracksAdminEdits;

    /**
     * The model's default values for attributes.
     *
     * @var array<string, mixed>
     */
    #[Override]
    protected $attributes = [
        'description' => null,
        'kind' => 'core',
        'icon' => null,
        'color' => null,
        'status' => 'operational',
        'status_note' => null,
    ];

    /**
     * Get the people who pinned it.
     *
     * @return BelongsToMany<User, $this>
     */
    public function pinnedByUsers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'node_category_pins')->withTimestamps();
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => NodeCategoryKind::class,
            'sort_order' => 'integer',
            'functions' => 'array',
        ];
    }
}
