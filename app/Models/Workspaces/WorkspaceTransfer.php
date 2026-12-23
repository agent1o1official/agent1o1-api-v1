<?php

declare(strict_types=1);

namespace App\Models\Workspaces;

use App\Models\Auth\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A time a workspace changed hands, kept so what happened before still belongs to its owner then.
 *
 * @property ?string $previous_owner_id
 */
#[Fillable(['workspace_id', 'previous_owner_id'])]
class WorkspaceTransfer extends Model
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
     * Get who gave the workspace away.
     *
     * @return BelongsTo<User, $this>
     */
    public function previousOwner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'previous_owner_id');
    }
}
