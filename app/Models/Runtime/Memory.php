<?php

declare(strict_types=1);

namespace App\Models\Runtime;

use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A durable fact a host remembers for a member across sessions, under a short key.
 *
 * @property-read Workspace $workspace
 * @property-read ?User $user
 */
#[Fillable(['workspace_id', 'scope', 'user_id', 'key', 'value', 'type', 'session_id'])]
#[Table(name: 'runtime_memories')]
class Memory extends Model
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
     * Get the member it is about.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
