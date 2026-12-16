<?php

declare(strict_types=1);

namespace App\Models\Channels;

use App\Enums\Channels\ChannelMessageStatus;
use App\Enums\Channels\MessageDirection;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A message in or out of an account, kept once per provider event or outgoing send.
 *
 * @property MessageDirection $direction
 * @property ChannelMessageStatus $status
 * @property ?array<string, mixed> $payload
 * @property int $attempts
 * @property-read ChannelAccount $account
 * @property-read ?ChannelConversation $conversation
 */
#[Fillable(['account_id', 'conversation_id', 'direction', 'idempotency_key', 'external_message_id', 'status', 'text', 'payload', 'attempts', 'error'])]
class ChannelMessage extends Model
{
    use HasUuids;
    use MassPrunable;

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
     * Get the conversation.
     *
     * @return BelongsTo<ChannelConversation, $this>
     */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(ChannelConversation::class, 'conversation_id');
    }

    /**
     * Get the ones old enough to delete; what an agent or Orb talked about stays in its own chat.
     *
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<', now()->subDays(config()->integer('channels.keep_messages_days')));
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'direction' => MessageDirection::class,
            'status' => ChannelMessageStatus::class,
            'payload' => 'array',
            'attempts' => 'integer',
        ];
    }
}
