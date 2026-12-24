<?php

declare(strict_types=1);

namespace App\Models\Orb;

use App\Enums\Orb\ReplyWatchStatus;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Override;

/**
 * An email thread a member is waiting on: Orb reminds them if nobody has replied by a date.
 *
 * @property string $workspace_id
 * @property string $user_id
 * @property ReplyWatchStatus $status
 * @property CarbonImmutable $remind_at
 * @property ?CarbonImmutable $created_at
 * @property-read Workspace $workspace
 * @property-read User $user
 */
#[Fillable(['workspace_id', 'user_id', 'mail_thread_id', 'subject', 'note', 'status', 'remind_at'])]
#[Table(name: 'orb_reply_watches')]
class ReplyWatch extends Model
{
    use HasUuids;

    /** @var array<string, mixed> */
    #[Override]
    protected $attributes = ['status' => 'waiting', 'subject' => null, 'note' => null];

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
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['status' => ReplyWatchStatus::class, 'remind_at' => 'datetime'];
    }
}
