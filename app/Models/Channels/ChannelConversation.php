<?php

declare(strict_types=1);

namespace App\Models\Channels;

use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One thread on an account (a chat, a DM, a Slack thread), and the destination answering it.
 *
 * @property ?array<string, mixed> $context
 * @property ?CarbonImmutable $last_inbound_at
 * @property ?CarbonImmutable $last_outbound_at
 * @property-read Workspace $workspace
 * @property-read ChannelAccount $account
 * @property-read ?ChannelIdentity $identity
 */
#[Fillable(['workspace_id', 'account_id', 'identity_id', 'thread_key', 'destination', 'destination_id', 'context', 'last_inbound_at', 'last_outbound_at'])]
class ChannelConversation extends Model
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
     * Get the account.
     *
     * @return BelongsTo<ChannelAccount, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(ChannelAccount::class, 'account_id');
    }

    /**
     * Get who it is with.
     *
     * @return BelongsTo<ChannelIdentity, $this>
     */
    public function identity(): BelongsTo
    {
        return $this->belongsTo(ChannelIdentity::class, 'identity_id');
    }

    /**
     * Get its messages.
     *
     * @return HasMany<ChannelMessage, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(ChannelMessage::class, 'conversation_id');
    }

    /**
     * Keep only what a member may read: Orb's chats are private to the member they are with.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function visibleTo(Builder $query, User $user): void
    {
        $query->where(fn (Builder $visible): Builder => $visible
            ->whereHas('identity', fn (Builder $identity): Builder => $identity->where('user_id', $user->id))
            ->orWhere('destination', '!=', 'orb')
            ->orWhere(fn (Builder $unrouted): Builder => $unrouted->whereNull('destination')->whereDoesntHave('identity', fn (Builder $identity): Builder => $identity->whereNotNull('user_id'))));
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'context' => 'array',
            'last_inbound_at' => 'datetime',
            'last_outbound_at' => 'datetime',
        ];
    }
}
