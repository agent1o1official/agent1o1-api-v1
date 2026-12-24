<?php

declare(strict_types=1);

namespace App\Models\Orb;

use App\Enums\Orb\ThreadKind;
use App\Models\Auth\User;
use App\Models\Channels\ChannelConversation;
use App\Models\Runtime\Session;
use App\Models\Workspaces\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A member's chat with Orb in a workspace: the one main thread, or a topic; all share Orb's memory of the member.
 *
 * Replies also go back to the messaging service the member last wrote from.
 *
 * @property ThreadKind $kind
 * @property ?CarbonImmutable $archived_at
 * @property ?CarbonImmutable $expires_at when a private chat is forgotten
 * @property ?CarbonImmutable $last_message_at
 * @property-read Workspace $workspace
 * @property-read User $user
 * @property-read ?Session $runtimeSession
 * @property-read ?ChannelConversation $replyTo
 * @property-read ?Task $task
 */
#[Fillable(['workspace_id', 'user_id', 'kind', 'title', 'notes', 'runtime_session_id', 'reply_to_conversation_id', 'archived_at', 'last_message_at', 'expires_at'])]
#[Table(name: 'orb_threads')]
class Thread extends Model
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
     * Get the member.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the runtime session that answers it.
     *
     * @return BelongsTo<Session, $this>
     */
    public function runtimeSession(): BelongsTo
    {
        return $this->belongsTo(Session::class, 'runtime_session_id');
    }

    /**
     * Get the channel conversation replies also go to.
     *
     * @return BelongsTo<ChannelConversation, $this>
     */
    public function replyTo(): BelongsTo
    {
        return $this->belongsTo(ChannelConversation::class, 'reply_to_conversation_id');
    }

    /**
     * Get the task whose chat it is.
     *
     * @return HasOne<Task, $this>
     */
    public function task(): HasOne
    {
        return $this->hasOne(Task::class);
    }

    /**
     * Get its messages.
     *
     * @return HasMany<Message, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(Message::class, 'thread_id');
    }

    /**
     * Determine if a private chat's time is up, so it is gone even before it is deleted.
     */
    public function hasExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => ThreadKind::class,
            'archived_at' => 'datetime',
            'last_message_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }
}
