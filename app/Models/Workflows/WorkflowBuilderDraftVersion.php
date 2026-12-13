<?php

declare(strict_types=1);

namespace App\Models\Workflows;

use App\Models\Auth\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A snapshot of a builder draft after one edit, to undo to.
 *
 * @phpstan-import-type Graph from Workflow
 *
 * @property Graph $graph_snapshot
 * @property-read WorkflowBuilderSession $session
 * @property-read ?User $triggeredBy
 */
#[Fillable(['session_id', 'triggered_by', 'graph_snapshot', 'label'])]
class WorkflowBuilderDraftVersion extends Model
{
    use HasUuids;

    /**
     * Get the session.
     *
     * @return BelongsTo<WorkflowBuilderSession, $this>
     */
    public function session(): BelongsTo
    {
        return $this->belongsTo(WorkflowBuilderSession::class, 'session_id');
    }

    /**
     * Get who made the edit.
     *
     * @return BelongsTo<User, $this>
     */
    public function triggeredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'triggered_by');
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['graph_snapshot' => 'array'];
    }
}
