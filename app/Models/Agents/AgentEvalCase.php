<?php

declare(strict_types=1);

namespace App\Models\Agents;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * One test case: a message to the agent and what its answer must satisfy.
 *
 * Removing one only hides it, so the runs that used it keep their results.
 *
 * @property list<array{type: string, value: string}> $assertions
 * @property int $position
 * @property-read AgentEvalSuite $suite
 */
#[Fillable(['suite_id', 'name', 'input', 'assertions', 'position'])]
class AgentEvalCase extends Model
{
    use HasUuids;
    use SoftDeletes;

    /**
     * Get the suite.
     *
     * @return BelongsTo<AgentEvalSuite, $this>
     */
    public function suite(): BelongsTo
    {
        return $this->belongsTo(AgentEvalSuite::class, 'suite_id');
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['assertions' => 'array', 'position' => 'integer'];
    }
}
