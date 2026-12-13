<?php

declare(strict_types=1);

namespace App\Models\Runtime;

use App\Enums\Integrations\ActionEffect;
use App\Enums\Runtime\ToolCallStatus;
use App\Models\Approvals\Approval;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A tool call a turn made, with its arguments and result.
 *
 * @property ToolCallStatus $status
 * @property ?ActionEffect $effect
 * @property ?array<string, mixed> $arguments
 * @property ?CarbonImmutable $started_at
 * @property ?CarbonImmutable $finished_at
 * @property-read Turn $turn
 * @property-read ?Approval $approval
 */
#[Fillable(['turn_id', 'session_id', 'tool_call_id', 'tool', 'arguments', 'result', 'status', 'effect', 'approval_id', 'started_at', 'finished_at'])]
#[Table(name: 'runtime_tool_calls')]
class ToolCall extends Model
{
    use HasUuids;

    /**
     * Get the turn.
     *
     * @return BelongsTo<Turn, $this>
     */
    public function turn(): BelongsTo
    {
        return $this->belongsTo(Turn::class, 'turn_id');
    }

    /**
     * Get the approval it waits on, if it needed one.
     *
     * @return BelongsTo<Approval, $this>
     */
    public function approval(): BelongsTo
    {
        return $this->belongsTo(Approval::class);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ToolCallStatus::class,
            'effect' => ActionEffect::class,
            'arguments' => 'array',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }
}
