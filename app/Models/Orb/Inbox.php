<?php

declare(strict_types=1);

namespace App\Models\Orb;

use App\Models\Auth\User;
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
 * A member's mailbox as Orb sorts it: which app, what it may draft, and the labels it files mail under.
 *
 * @property string $workspace_id
 * @property string $user_id
 * @property ?string $app
 * @property bool $enabled
 * @property bool $draft_replies
 * @property bool $known_senders_only
 * @property bool $skip_labelled
 * @property ?string $drafting_instructions
 * @property ?CarbonImmutable $enabled_at
 * @property ?CarbonImmutable $last_checked_at
 * @property ?string $last_error
 * @property-read Workspace $workspace
 * @property-read User $user
 */
#[Fillable(['workspace_id', 'user_id', 'app', 'enabled', 'draft_replies', 'known_senders_only', 'skip_labelled', 'drafting_instructions', 'enabled_at', 'last_checked_at', 'last_error'])]
#[Table(name: 'orb_inboxes')]
class Inbox extends Model
{
    use HasUuids;

    /** @var array<string, mixed> */
    #[Override]
    protected $attributes = ['app' => null, 'enabled' => false, 'draft_replies' => true, 'known_senders_only' => true, 'skip_labelled' => true, 'drafting_instructions' => null, 'enabled_at' => null, 'last_checked_at' => null, 'last_error' => null];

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
     * Get its labels in order.
     *
     * @return HasMany<InboxLabel, $this>
     */
    public function labels(): HasMany
    {
        return $this->hasMany(InboxLabel::class)->orderBy('position')->orderBy('name');
    }

    /**
     * Get the emails handled.
     *
     * @return HasMany<InboxMessage, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(InboxMessage::class);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['enabled' => 'boolean', 'draft_replies' => 'boolean', 'known_senders_only' => 'boolean', 'skip_labelled' => 'boolean', 'enabled_at' => 'datetime', 'last_checked_at' => 'datetime'];
    }
}
