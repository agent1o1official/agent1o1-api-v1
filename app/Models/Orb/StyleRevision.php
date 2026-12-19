<?php

declare(strict_types=1);

namespace App\Models\Orb;

use App\Enums\Orb\StyleKind;
use App\Enums\Orb\StyleSource;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One version of a member's style notes; the newest of a kind is the one Orb follows.
 *
 * @property StyleKind $kind
 * @property int $version
 * @property string $notes
 * @property StyleSource $source
 */
#[Fillable(['workspace_id', 'user_id', 'kind', 'version', 'notes', 'source', 'reason'])]
#[Table(name: 'orb_style_revisions')]
class StyleRevision extends Model
{
    use HasUuids;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['kind' => StyleKind::class, 'version' => 'integer', 'source' => StyleSource::class];
    }
}
