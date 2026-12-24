<?php

declare(strict_types=1);

namespace App\Models\Workflows;

use App\Enums\Workflows\PublishRequestStatus;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A request to publish a workflow's changes, holding the copy the reviewer sees and approves.
 *
 * Approving publishes exactly that copy, even if the draft changed since.
 *
 * @phpstan-import-type Graph from Workflow
 *
 * @property PublishRequestStatus $status
 * @property Graph $graph
 * @property Graph $editor_graph
 * @property ?CarbonImmutable $reviewed_at
 * @property-read Workspace $workspace
 * @property-read Workflow $workflow
 * @property-read ?User $requester
 * @property-read ?User $reviewer
 * @property-read ?WorkflowVersion $publishedVersion
 */
#[Fillable(['workspace_id', 'workflow_id', 'requested_by', 'status', 'notes', 'graph', 'editor_graph', 'graph_fingerprint', 'base_version_id'])]
class WorkflowPublishRequest extends Model
{
    use HasUuids;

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
     * Get the workflow.
     *
     * @return BelongsTo<Workflow, $this>
     */
    public function workflow(): BelongsTo
    {
        return $this->belongsTo(Workflow::class);
    }

    /**
     * Get who asked.
     *
     * @return BelongsTo<User, $this>
     */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /**
     * Get who reviewed.
     *
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /**
     * Get the version live when it was asked.
     *
     * @return BelongsTo<WorkflowVersion, $this>
     */
    public function baseVersion(): BelongsTo
    {
        return $this->belongsTo(WorkflowVersion::class, 'base_version_id');
    }

    /**
     * Get the version approving it published.
     *
     * @return BelongsTo<WorkflowVersion, $this>
     */
    public function publishedVersion(): BelongsTo
    {
        return $this->belongsTo(WorkflowVersion::class, 'published_version_id');
    }

    /** Determine whether it is still waiting. */
    public function isPending(): bool
    {
        return $this->status === PublishRequestStatus::Pending;
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => PublishRequestStatus::class,
            'graph' => 'array',
            'editor_graph' => 'array',
            'reviewed_at' => 'datetime',
        ];
    }
}
