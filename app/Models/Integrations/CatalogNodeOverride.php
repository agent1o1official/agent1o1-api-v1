<?php

declare(strict_types=1);

namespace App\Models\Integrations;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A super admin's flag on one node: beta, deprecated or hidden, with a note; a hidden node is no longer offered, but graphs that hold one still run.
 *
 * @property string $node_type
 * @property string $status
 * @property ?string $note
 */
#[Fillable(['node_type', 'status', 'note'])]
class CatalogNodeOverride extends Model
{
    use HasUuids;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [];
    }
}
