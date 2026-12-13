<?php

declare(strict_types=1);

namespace App\Models\Runtime;

use App\Enums\Runtime\ToolCallStatus;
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
 * @property ?array<string, mixed> $arguments
 * @property ?CarbonImmutable $started_at
 * @property ?CarbonImmutable $finished_at
 * @property-read Turn $turn
 */
#[Fillable(['turn_id', 'session_id', 'tool_call_id', 'tool', 'arguments', 'result', 'status', 'started_at', 'finished_at'])]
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
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ToolCallStatus::class,
            'arguments' => 'array',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }
}
