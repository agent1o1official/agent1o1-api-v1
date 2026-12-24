<?php

declare(strict_types=1);

namespace App\Models\Approvals;

use App\Enums\Approvals\ApprovalRecommendation;
use App\Enums\Approvals\ApprovalSource;
use App\Enums\Approvals\ApprovalStatus;
use App\Enums\Workspaces\Role;
use App\Models\Auth\User;
use App\Models\Runs\NodeRun;
use App\Models\Runs\Run;
use App\Models\Workspaces\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Override;

/**
 * A decision someone must make before work goes on: a workflow step, an agent's action, or an Orb action.
 *
 * It says where the work would go and to whom, previews what would be sent,
 * and carries the requester's recommendation and safety verdict.
 *
 * @property ApprovalSource $source
 * @property ApprovalStatus $status
 * @property ?ApprovalRecommendation $recommendation
 * @property ?list<string> $recipients
 * @property ?array<string, mixed> $payload
 * @property ?array{title: ?string, instructions: ?string, fields: list<array{key: string, label: string, type: string, required: bool, options: list<string>, help: ?string, default: mixed}>} $form
 * @property ?array{level: string, reasons: list<string>} $safety_verdict
 * @property ?list<string> $approver_ids
 * @property ?array<string, mixed> $decision_inputs
 * @property ?array<string, mixed> $edited_arguments
 * @property bool $remember_decision
 * @property bool $stop_requested
 * @property CarbonImmutable $requested_at
 * @property ?CarbonImmutable $expires_at
 * @property ?CarbonImmutable $decided_at
 * @property-read Workspace $workspace
 * @property-read ?Run $run
 * @property-read ?NodeRun $nodeRun
 */
#[Fillable(['workspace_id', 'source', 'subject_type', 'subject_id', 'run_id', 'node_run_id', 'dedupe_key', 'title', 'summary', 'destination', 'recipients', 'content_preview', 'payload', 'form', 'recommendation', 'recommendation_reason', 'safety_verdict', 'approver_ids', 'requested_by', 'requested_at', 'expires_at'])]
class Approval extends Model
{
    use HasUuids;

    /**
     * The model's default values for attributes.
     *
     * @var array<string, mixed>
     */
    #[Override]
    protected $attributes = [
        'status' => 'pending',
        'remember_decision' => false,
        'stop_requested' => false,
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
     * Get what is waiting on the decision.
     *
     * @return MorphTo<Model, $this>
     */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Get the run that is waiting.
     *
     * @return BelongsTo<Run, $this>
     */
    public function run(): BelongsTo
    {
        return $this->belongsTo(Run::class);
    }

    /**
     * Get the step that is waiting.
     *
     * @return BelongsTo<NodeRun, $this>
     */
    public function nodeRun(): BelongsTo
    {
        return $this->belongsTo(NodeRun::class);
    }

    /**
     * Get who asked.
     *
     * @return BelongsTo<User, $this>
     */
    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /**
     * Get who decided.
     *
     * @return BelongsTo<User, $this>
     */
    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /** Determine whether it can still be decided. */
    public function isOpen(): bool
    {
        return $this->status === ApprovalStatus::Pending && ($this->expires_at === null || $this->expires_at->isFuture());
    }

    /** Determine whether a member may decide it: a named approver or the owner, or anyone with the source's permission when none is named. */
    public function canBeDecidedBy(User $user): bool
    {
        $role = $this->workspace->roleOf($user);

        if ($role === null) {
            return false;
        }

        if ($this->approver_ids !== null && $this->approver_ids !== []) {
            return $role === Role::Owner || in_array($user->id, $this->approver_ids, true);
        }

        return $role->has($this->source->permission());
    }

    /** Determine whether a member may see it: an Orb action is private to the member whose Orb asked, and to the owner. */
    public function isVisibleTo(User $user): bool
    {
        return $this->source !== ApprovalSource::OrbAction || $this->canBeDecidedBy($user);
    }

    /**
     * Keep the ones a member may see.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function visibleTo(Builder $query, User $user, Workspace $workspace): void
    {
        if ($workspace->roleOf($user) === Role::Owner) {
            return;
        }

        $query->where(fn (Builder $query): Builder => $query->where('source', '!=', ApprovalSource::OrbAction)->orWhereJsonContains('approver_ids', $user->id));
    }

    /**
     * Keep the ones still waiting.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function pending(Builder $query): void
    {
        $query->where('status', ApprovalStatus::Pending);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'source' => ApprovalSource::class,
            'status' => ApprovalStatus::class,
            'recommendation' => ApprovalRecommendation::class,
            'recipients' => 'array',
            'payload' => 'array',
            'form' => 'array',
            'safety_verdict' => 'array',
            'approver_ids' => 'array',
            'decision_inputs' => 'array',
            'edited_arguments' => 'array',
            'remember_decision' => 'boolean',
            'stop_requested' => 'boolean',
            'requested_at' => 'datetime',
            'expires_at' => 'datetime',
            'decided_at' => 'datetime',
        ];
    }
}
