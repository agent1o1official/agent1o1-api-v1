<?php

declare(strict_types=1);

namespace App\Models\Runtime;

use App\Enums\Runtime\TurnErrorCode;
use App\Enums\Runtime\TurnStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Override;

/**
 * One answer to one member message: queued, run with tools, then settled.
 *
 * @property TurnStatus $status
 * @property ?string $run_id
 * @property int $credits
 * @property int $continuations how many times it carried on in another job
 * @property ?array<string, mixed> $usage
 * @property ?TurnErrorCode $error_code
 * @property ?CarbonImmutable $cancel_requested_at
 * @property ?CarbonImmutable $started_at
 * @property ?CarbonImmutable $finished_at
 * @property-read Session $session
 * @property-read Message $userMessage
 * @property-read ?Message $replyMessage
 */
#[Fillable(['session_id', 'run_id', 'user_message_id', 'reply_message_id', 'status', 'model', 'credits', 'usage', 'error_code', 'error', 'cancel_requested_at', 'continuations', 'started_at', 'finished_at'])]
#[Table(name: 'runtime_turns')]
class Turn extends Model
{
    use HasUuids;

    /** @var array<string, mixed> */
    #[Override]
    protected $attributes = ['continuations' => 0];

    /**
     * Get the session.
     *
     * @return BelongsTo<Session, $this>
     */
    public function session(): BelongsTo
    {
        return $this->belongsTo(Session::class, 'session_id');
    }

    /**
     * Get the message it answers.
     *
     * @return BelongsTo<Message, $this>
     */
    public function userMessage(): BelongsTo
    {
        return $this->belongsTo(Message::class, 'user_message_id');
    }

    /**
     * Get its reply.
     *
     * @return BelongsTo<Message, $this>
     */
    public function replyMessage(): BelongsTo
    {
        return $this->belongsTo(Message::class, 'reply_message_id');
    }

    /**
     * Get the tool calls it made.
     *
     * @return HasMany<ToolCall, $this>
     */
    public function toolCalls(): HasMany
    {
        return $this->hasMany(ToolCall::class, 'turn_id');
    }

    /** Determine whether someone asked to stop it, reading the latest value. */
    public function isCancelRequested(): bool
    {
        return self::query()->whereKey($this->id)->whereNotNull('cancel_requested_at')->exists();
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => TurnStatus::class,
            'credits' => 'integer',
            'continuations' => 'integer',
            'usage' => 'array',
            'error_code' => TurnErrorCode::class,
            'cancel_requested_at' => 'datetime',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }
}
