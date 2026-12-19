<?php

declare(strict_types=1);

namespace App\Models\Workflows;

use App\Enums\Workflows\BuilderMessageStatus;
use App\Enums\Workflows\BuilderSessionStatus;
use App\Exceptions\Workflows\BuilderConflict;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Override;

/**
 * A chat that edits a draft graph for a member, through the builder agent's tools and the canvas, until it is promoted to a workflow.
 *
 * The draft has the workflow graph's own shape, so promoting it needs no
 * conversion. `draft_lock_version` keeps the agent and the canvas from
 * overwriting each other's edits.
 *
 * @phpstan-import-type Graph from Workflow
 *
 * @property ?Graph $draft_graph
 * @property int $draft_lock_version
 * @property BuilderSessionStatus $status
 * @property ?CarbonImmutable $last_activity_at
 * @property-read Workspace $workspace
 * @property-read User $user
 * @property-read ?Workflow $workflow
 */
#[Fillable(['workspace_id', 'user_id', 'workflow_id', 'workflow_graph_hash', 'title', 'draft_graph', 'status', 'last_activity_at'])]
class WorkflowBuilderSession extends Model
{
    use HasUuids;

    public const string DEFAULT_TITLE = 'Untitled workflow';

    public const int MAX_DRAFT_VERSIONS = 100;

    public const int STALE_REPLY_MINUTES = 10;

    public const string FAILURE_MESSAGE = "The assistant couldn't finish this reply. Any changes it already made to the draft are kept: send your message again to continue.";

    /** @var array<string, mixed> */
    #[Override]
    protected $attributes = [
        'title' => self::DEFAULT_TITLE,
        'draft_lock_version' => 0,
        'status' => 'active',
    ];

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
     * Get who started it.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the workflow it was opened on or promoted into.
     *
     * @return BelongsTo<Workflow, $this>
     */
    public function workflow(): BelongsTo
    {
        return $this->belongsTo(Workflow::class);
    }

    /**
     * Get its undo history.
     *
     * @return HasMany<WorkflowBuilderDraftVersion, $this>
     */
    public function draftVersions(): HasMany
    {
        return $this->hasMany(WorkflowBuilderDraftVersion::class, 'session_id');
    }

    /**
     * Get its messages.
     *
     * @return HasMany<WorkflowBuilderMessage, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(WorkflowBuilderMessage::class, 'session_id');
    }

    /**
     * Get the draft, empty when nothing was added yet.
     *
     * @return Graph
     */
    public function currentGraph(): array
    {
        return $this->draft_graph ?? ['nodes' => [], 'edges' => []];
    }

    /**
     * Refuse changes to an archived session.
     *
     * @throws BuilderConflict
     */
    public function assertEditable(): void
    {
        if (! $this->status->isEditable()) {
            throw BuilderConflict::archived();
        }
    }

    /** Fail replies in flight longer than any turn runs, so a lost worker doesn't block the session. */
    public function failStaleReplies(): void
    {
        $this->messages()
            ->where('role', 'assistant')
            ->whereIn('processing_status', [BuilderMessageStatus::Pending, BuilderMessageStatus::Processing])
            ->where('updated_at', '<', now()->subMinutes(self::STALE_REPLY_MINUTES))
            ->update(['processing_status' => BuilderMessageStatus::Failed, 'error_message' => self::FAILURE_MESSAGE, 'updated_at' => now()]);
    }

    /** Determine whether a reply is still being written. */
    public function hasReplyInFlight(): bool
    {
        return $this->messages()
            ->where('role', 'assistant')
            ->whereIn('processing_status', [BuilderMessageStatus::Pending, BuilderMessageStatus::Processing])
            ->exists();
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'draft_graph' => 'array',
            'draft_lock_version' => 'integer',
            'status' => BuilderSessionStatus::class,
            'last_activity_at' => 'datetime',
        ];
    }
}
