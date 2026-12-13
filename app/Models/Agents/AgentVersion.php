<?php

declare(strict_types=1);

namespace App\Models\Agents;

use App\Models\Auth\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A published agent, fixed: what its draft was when published, run by triggers and channels until a newer one is published.
 *
 * @property int $version
 * @property array<string, mixed> $snapshot
 * @property-read Agent $agent
 * @property-read ?User $publisher
 */
#[Fillable(['agent_id', 'version', 'snapshot', 'note', 'published_by'])]
class AgentVersion extends Model
{
    use HasUuids;

    /**
     * Get the agent.
     *
     * @return BelongsTo<Agent, $this>
     */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    /**
     * Get who published it.
     *
     * @return BelongsTo<User, $this>
     */
    public function publisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'snapshot' => 'array',
        ];
    }
}
