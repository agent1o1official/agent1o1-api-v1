<?php

declare(strict_types=1);

namespace App\Models\Runtime;

use App\Enums\Runtime\TurnStatus;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A conversation the runtime answers, owned by a host (an Orb thread, an agent) that supplies its instructions, model and tools.
 *
 * @property string $host
 * @property ?string $host_id
 * @property ?string $parent_session_id
 * @property ?CarbonImmutable $last_activity_at
 * @property-read Workspace $workspace
 * @property-read ?User $user
 */
#[Fillable(['workspace_id', 'user_id', 'host', 'host_id', 'title', 'last_activity_at', 'parent_session_id'])]
#[Table(name: 'runtime_sessions')]
class Session extends Model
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
     * Get the member it talks with.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get its messages.
     *
     * @return HasMany<Message, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(Message::class, 'session_id');
    }

    /**
     * Get its turns.
     *
     * @return HasMany<Turn, $this>
     */
    public function turns(): HasMany
    {
        return $this->hasMany(Turn::class, 'session_id');
    }

    /** Get the turn holding the session, leaving out one from a dead worker. */
    public function inFlightTurn(): ?Turn
    {
        return $this->turns()
            ->whereIn('status', TurnStatus::inFlight())
            ->where('updated_at', '>', now()->subMinutes(config()->integer('runtime.turn_stale_after_minutes')))
            ->first();
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['last_activity_at' => 'datetime'];
    }
}
