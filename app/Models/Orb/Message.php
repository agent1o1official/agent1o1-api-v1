<?php

declare(strict_types=1);

namespace App\Models\Orb;

use App\Enums\Orb\MessageKind;
use App\Enums\Orb\MessageRole;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Override;

/**
 * A message in an Orb thread as the member sees it: their words, or Orb's text, card, task update or result.
 *
 * @property MessageRole $role
 * @property MessageKind $kind
 * @property ?array<string, mixed> $card
 * @property ?list<string> $attachments
 * @property bool $failed
 * @property-read Thread $thread
 */
#[Fillable(['thread_id', 'role', 'kind', 'content', 'card', 'attachments', 'source', 'runtime_turn_id', 'failed'])]
#[Table(name: 'orb_messages')]
class Message extends Model
{
    use HasUuids;

    /** @var array<string, mixed> */
    #[Override]
    protected $attributes = ['kind' => 'text', 'failed' => false];

    /**
     * Get the thread.
     *
     * @return BelongsTo<Thread, $this>
     */
    public function thread(): BelongsTo
    {
        return $this->belongsTo(Thread::class, 'thread_id');
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'role' => MessageRole::class,
            'kind' => MessageKind::class,
            'card' => 'array',
            'attachments' => 'array',
            'failed' => 'boolean',
        ];
    }
}
