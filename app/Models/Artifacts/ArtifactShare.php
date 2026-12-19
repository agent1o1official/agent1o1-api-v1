<?php

declare(strict_types=1);

namespace App\Models\Artifacts;

use App\Models\Auth\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A member a piece of work is shared with, across all its versions.
 *
 * @property-read User $user
 */
#[Fillable(['group_id', 'user_id', 'granted_by'])]
class ArtifactShare extends Model
{
    use HasUuids;

    /**
     * Get the member.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
