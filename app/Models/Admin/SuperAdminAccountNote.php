<?php

declare(strict_types=1);

namespace App\Models\Admin;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A note super admins keep on a user or workspace, for each other.
 *
 * @property-read ?SuperAdmin $author
 */
#[Fillable(['subject_type', 'subject_id', 'super_admin_id', 'body'])]
class SuperAdminAccountNote extends Model
{
    use HasUuids;

    /**
     * Get who wrote it.
     *
     * @return BelongsTo<SuperAdmin, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(SuperAdmin::class, 'super_admin_id');
    }
}
