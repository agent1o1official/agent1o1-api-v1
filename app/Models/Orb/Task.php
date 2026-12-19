<?php

declare(strict_types=1);

namespace App\Models\Orb;

use App\Enums\Orb\TaskOrigin;
use App\Enums\Orb\TaskPreset;
use App\Enums\Orb\TaskStatus;
use App\Models\Auth\User;
use App\Models\Triggers\Trigger;
use App\Models\Workspaces\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Override;

/**
 * Something a member and Orb are working on, with its own steps and chat; a scheduled task repeats through its trigger.
 *
 * Orb may close a one-off task when its work is done; the member can reopen it.
 *
 * @property TaskStatus $status
 * @property bool $needs_input
 * @property TaskOrigin $origin
 * @property ?TaskPreset $preset
 * @property bool $quiet
 * @property ?array<string, mixed> $options
 * @property ?CarbonImmutable $last_run_at
 * @property ?CarbonImmutable $completed_at
 * @property-read Workspace $workspace
 * @property-read User $user
 * @property-read ?Thread $thread
 * @property-read ?Trigger $trigger
 */
#[Fillable(['workspace_id', 'user_id', 'thread_id', 'title', 'instructions', 'status', 'needs_input', 'origin', 'preset', 'quiet', 'trigger_id', 'last_run_at', 'completed_at', 'options'])]
#[Table(name: 'orb_tasks')]
class Task extends Model
{
    use HasUuids;

    /** @var array<string, mixed> */
    #[Override]
    protected $attributes = ['status' => 'active', 'needs_input' => false, 'origin' => 'ask', 'quiet' => false, 'options' => null];

    /** Determine whether it is on the Active list. */
    public function isActive(): bool
    {
        return $this->status === TaskStatus::Active;
    }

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
     * Get the member.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get its own chat.
     *
     * @return BelongsTo<Thread, $this>
     */
    public function thread(): BelongsTo
    {
        return $this->belongsTo(Thread::class);
    }

    /**
     * Get the schedule it repeats on.
     *
     * @return BelongsTo<Trigger, $this>
     */
    public function trigger(): BelongsTo
    {
        return $this->belongsTo(Trigger::class);
    }

    /**
     * Get its steps in order.
     *
     * @return HasMany<TaskStep, $this>
     */
    public function steps(): HasMany
    {
        return $this->hasMany(TaskStep::class)->orderBy('position');
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => TaskStatus::class,
            'needs_input' => 'boolean',
            'origin' => TaskOrigin::class,
            'preset' => TaskPreset::class,
            'quiet' => 'boolean',
            'options' => 'array',
            'last_run_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }
}
