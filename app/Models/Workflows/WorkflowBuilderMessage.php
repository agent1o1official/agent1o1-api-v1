<?php

declare(strict_types=1);

namespace App\Models\Workflows;

use App\Enums\Workflows\BuilderMessageMode;
use App\Enums\Workflows\BuilderMessageStatus;
use App\Models\Ai\ModelCatalog;
use App\Models\Auth\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Override;

/**
 * One message in a builder chat: a member's, or the assistant's reply with what it changed.
 *
 * @property string $role
 * @property BuilderMessageMode $mode
 * @property BuilderMessageStatus $processing_status
 * @property ?list<array<string, mixed>> $actions
 * @property ?array{nodes?: list<string>, credentials?: list<string>} $context
 * @property ?list<string> $attachments the workspace files sent with it
 * @property-read WorkflowBuilderSession $session
 * @property-read ?User $user
 * @property-read ?ModelCatalog $modelCatalog
 */
#[Fillable(['session_id', 'draft_version_id', 'user_id', 'model_catalog_id', 'role', 'mode', 'content', 'actions', 'context', 'attachments', 'processing_status', 'error_message'])]
class WorkflowBuilderMessage extends Model
{
    use HasUuids;

    /** @var array<string, mixed> */
    #[Override]
    protected $attributes = [
        'processing_status' => 'completed',
        'mode' => 'build',
    ];

    /**
     * Get the session.
     *
     * @return BelongsTo<WorkflowBuilderSession, $this>
     */
    public function session(): BelongsTo
    {
        return $this->belongsTo(WorkflowBuilderSession::class, 'session_id');
    }

    /**
     * Get who sent it; null on replies.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the model picked for the turn, or the one that answered.
     *
     * @return BelongsTo<ModelCatalog, $this>
     */
    public function modelCatalog(): BelongsTo
    {
        return $this->belongsTo(ModelCatalog::class, 'model_catalog_id');
    }

    /**
     * Get the snapshot the reply's last edit made.
     *
     * @return BelongsTo<WorkflowBuilderDraftVersion, $this>
     */
    public function draftVersion(): BelongsTo
    {
        return $this->belongsTo(WorkflowBuilderDraftVersion::class, 'draft_version_id');
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'mode' => BuilderMessageMode::class,
            'processing_status' => BuilderMessageStatus::class,
            'actions' => 'array',
            'context' => 'array',
            'attachments' => 'array',
        ];
    }
}
