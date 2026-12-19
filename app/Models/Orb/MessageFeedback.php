<?php

declare(strict_types=1);

namespace App\Models\Orb;

use App\Enums\Orb\FeedbackRating;
use App\Enums\Orb\FeedbackStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A member's rating of one of Orb's replies, with what they said about it and what it changed.
 *
 * @property FeedbackRating $rating
 * @property ?string $comment
 * @property FeedbackStatus $status
 * @property ?array<string, mixed> $applied_change
 * @property string $workspace_id
 * @property string $user_id
 * @property-read Message $message
 */
#[Fillable(['message_id', 'workspace_id', 'user_id', 'rating', 'comment', 'status', 'applied_change'])]
#[Table(name: 'orb_message_feedback')]
class MessageFeedback extends Model
{
    use HasUuids;

    /**
     * Get the reply it is about.
     *
     * @return BelongsTo<Message, $this>
     */
    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class, 'message_id');
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['rating' => FeedbackRating::class, 'status' => FeedbackStatus::class, 'applied_change' => 'array'];
    }
}
