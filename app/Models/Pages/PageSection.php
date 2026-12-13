<?php

declare(strict_types=1);

namespace App\Models\Pages;

use App\Models\Workspaces\Workspace;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A block saved to reuse across the workspace's pages.
 *
 * @property array<string, mixed> $block
 * @property-read Workspace $workspace
 */
#[Fillable(['workspace_id', 'created_by', 'name', 'block'])]
class PageSection extends Model
{
    use HasUuids;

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
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['block' => 'array'];
    }
}
