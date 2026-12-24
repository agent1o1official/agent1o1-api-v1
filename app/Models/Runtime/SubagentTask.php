<?php

declare(strict_types=1);

namespace App\Models\Runtime;

use App\Enums\Runtime\SubagentTaskStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A task a session handed to a sub-agent, run in a child session of its own, until the parent collects its answer.
 *
 * @property SubagentTaskStatus $status
 * @property ?CarbonImmutable $collected_at
 * @property ?CarbonImmutable $finished_at
 * @property-read Session $parentSession
 * @property-read Session $session
 */
#[Fillable(['workspace_id', 'parent_session_id', 'session_id', 'target', 'task', 'status', 'result', 'error', 'collected_at', 'finished_at'])]
#[Table(name: 'runtime_subagent_tasks')]
class SubagentTask extends Model
{
    use HasUuids;

    /**
     * Get the session that handed it out.
     *
     * @return BelongsTo<Session, $this>
     */
    public function parentSession(): BelongsTo
    {
        return $this->belongsTo(Session::class, 'parent_session_id');
    }

    /**
     * Get the child session working on it.
     *
     * @return BelongsTo<Session, $this>
     */
    public function session(): BelongsTo
    {
        return $this->belongsTo(Session::class, 'session_id');
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => SubagentTaskStatus::class,
            'collected_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }
}
