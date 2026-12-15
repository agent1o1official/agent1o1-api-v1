<?php

declare(strict_types=1);

namespace App\Models\Runtime;

use App\Enums\Runtime\MessageRole;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One message of a session: a member's, or a reply with the tool calls it made.
 *
 * @property MessageRole $role
 * @property ?list<array<string, mixed>> $tool_calls
 * @property ?list<array<string, mixed>> $tool_results
 * @property ?array<string, mixed> $usage
 * @property ?list<string> $attachments
 * @property ?list<array{number: int, ref: string, source: string, url: ?string, snippet: string}> $citations
 * @property-read Session $session
 */
#[Fillable(['session_id', 'turn_id', 'role', 'content', 'tool_calls', 'tool_results', 'usage', 'compacted_into_id', 'attachments', 'citations'])]
#[Table(name: 'runtime_messages')]
class Message extends Model
{
    use HasUuids;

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
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'role' => MessageRole::class,
            'tool_calls' => 'array',
            'tool_results' => 'array',
            'usage' => 'array',
            'attachments' => 'array',
            'citations' => 'array',
        ];
    }
}
