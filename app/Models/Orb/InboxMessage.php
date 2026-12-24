<?php

declare(strict_types=1);

namespace App\Models\Orb;

use App\Enums\Orb\InboxMessageStatus;
use App\Enums\Orb\InboxReplyStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One email Orb looked at: what it filed it under, and the reply it wrote; the email itself is not kept.
 *
 * @property string $inbox_id
 * @property ?string $thread_id
 * @property InboxMessageStatus $status
 * @property ?list<string> $labels
 * @property ?InboxReplyStatus $reply_status
 * @property ?string $draft_id
 * @property ?string $draft_hash
 * @property int $attempts how many times sorting it was tried
 * @property ?string $snippet the start of the email's text, shown in the list
 */
#[Fillable(['inbox_id', 'provider_message_id', 'thread_id', 'from', 'subject', 'received_at', 'status', 'labels', 'archived', 'note', 'reply', 'reply_status', 'draft_id', 'draft_hash', 'snippet', 'attempts'])]
#[Table(name: 'orb_inbox_messages')]
class InboxMessage extends Model
{
    use HasUuids;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['received_at' => 'datetime', 'status' => InboxMessageStatus::class, 'attempts' => 'integer', 'labels' => 'array', 'archived' => 'boolean', 'reply_status' => InboxReplyStatus::class];
    }
}
