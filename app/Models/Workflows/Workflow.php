<?php

declare(strict_types=1);

namespace App\Models\Workflows;

use App\Enums\Workflows\WorkflowStatus;
use App\Models\Auth\User;
use App\Models\Runs\Run;
use App\Models\Workspaces\Workspace;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Override;

/**
 * A playbook: a draft graph of steps people edit, and the published versions runs use.
 *
 * Every draft save bumps graph_version, so a stale copy can't overwrite
 * someone else's edits. Internal workflows are hidden children the engine
 * manages, such as a looped step's.
 *
 * @phpstan-type GraphNode array{key: string, type: string, config: array<string, mixed>, position?: ?array<string, mixed>, pinned_data?: ?array<string, mixed>}
 * @phpstan-type GraphEdge array{from: string, to: string, condition: ?string}
 * @phpstan-type Graph array{nodes: list<GraphNode>, edges: list<GraphEdge>}
 *
 * @property WorkflowStatus $status
 * @property ?array<string, mixed> $input_schema
 * @property-read Workspace $workspace
 * @property-read ?WorkflowVersion $currentVersion
 */
#[Fillable(['workspace_id', 'folder_id', 'name', 'slug', 'description', 'input_schema', 'created_by', 'is_internal', 'allow_slack_runs'])]
class Workflow extends Model
{
    use HasUuids, SoftDeletes;

    /**
     * The model's default values for attributes.
     *
     * @var array<string, mixed>
     */
    #[Override]
    protected $attributes = [
        'status' => 'draft',
        'has_unpublished_changes' => false,
        'graph_version' => 0,
        'is_internal' => false,
        'allow_slack_runs' => false,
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
     * Get its folder.
     *
     * @return BelongsTo<Folder, $this>
     */
    public function folder(): BelongsTo
    {
        return $this->belongsTo(Folder::class);
    }

    /**
     * Get its tags.
     *
     * @return BelongsToMany<Tag, $this>
     */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class, 'tag_workflow');
    }

    /**
     * Get who made it.
     *
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Get the requests to review its changes.
     *
     * @return HasMany<WorkflowPublishRequest, $this>
     */
    public function publishRequests(): HasMany
    {
        return $this->hasMany(WorkflowPublishRequest::class);
    }

    /**
     * Get its published versions.
     *
     * @return HasMany<WorkflowVersion, $this>
     */
    public function versions(): HasMany
    {
        return $this->hasMany(WorkflowVersion::class);
    }

    /**
     * Get the version that is live.
     *
     * @return BelongsTo<WorkflowVersion, $this>
     */
    public function currentVersion(): BelongsTo
    {
        return $this->belongsTo(WorkflowVersion::class, 'current_version_id');
    }

    /**
     * Get its draft steps.
     *
     * @return HasMany<WorkflowNode, $this>
     */
    public function nodes(): HasMany
    {
        return $this->hasMany(WorkflowNode::class);
    }

    /**
     * Get its draft connections.
     *
     * @return HasMany<WorkflowEdge, $this>
     */
    public function edges(): HasMany
    {
        return $this->hasMany(WorkflowEdge::class);
    }

    /**
     * Get the members who starred it.
     *
     * @return BelongsToMany<User, $this>
     */
    public function favoritedByUsers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'workflow_favorites')->withTimestamps();
    }

    /**
     * Get its runs.
     *
     * @return HasMany<Run, $this>
     */
    public function runs(): HasMany
    {
        return $this->hasMany(Run::class);
    }

    /** Determine whether a version is live. */
    public function isPublished(): bool
    {
        return $this->current_version_id !== null;
    }

    /**
     * Get the draft as runs and validation see it, with pinned data and without positions.
     *
     * @return Graph
     */
    public function draftGraph(): array
    {
        return $this->graph(withPositions: false, withPins: true);
    }

    /**
     * Get the draft as the canvas sees it, with positions and without pins; what a version records and restores.
     *
     * @return Graph
     */
    public function editorGraph(): array
    {
        return $this->graph(withPositions: true, withPins: false);
    }

    /** Get a hash of the draft as an author sees it, independent of row order, so a later save by someone else can be noticed. */
    public function graphFingerprint(): string
    {
        return self::fingerprintOf($this->editorGraph());
    }

    /** Get a hash of the draft as it would run, pinned data included, so a change to only a pin is noticed too. */
    public function publishFingerprint(): string
    {
        return self::fingerprintOf($this->draftGraph());
    }

    /**
     * Get a hash of a graph that doesn't depend on the order of its rows.
     *
     * @param  Graph  $graph
     */
    public static function fingerprintOf(array $graph): string
    {
        usort($graph['nodes'], fn (array $first, array $second): int => $first['key'] <=> $second['key']);
        usort($graph['edges'], fn (array $first, array $second): int => json_encode($first, JSON_THROW_ON_ERROR) <=> json_encode($second, JSON_THROW_ON_ERROR));

        return hash('sha256', json_encode($graph, JSON_THROW_ON_ERROR));
    }

    /**
     * Keep the workflows people author, leaving out the engine's hidden children.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function visible(Builder $query): void
    {
        $query->where('is_internal', false);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => WorkflowStatus::class,
            'has_unpublished_changes' => 'boolean',
            'graph_version' => 'integer',
            'input_schema' => 'array',
            'is_internal' => 'boolean',
            'allow_slack_runs' => 'boolean',
        ];
    }

    /**
     * Read the draft rows as a graph.
     *
     * @return Graph
     */
    private function graph(bool $withPositions, bool $withPins): array
    {
        $nodes = $this->nodes()->oldest()->orderBy('id')->get();
        $keysById = $nodes->pluck('key', 'id')->all();
        $graphNodes = [];

        foreach ($nodes as $node) {
            $graphNodes[] = [
                'key' => $node->key,
                'type' => $node->type,
                'config' => $node->config ?? [],
                ...($withPositions ? ['position' => $node->position] : []),
                ...($withPins ? ['pinned_data' => $node->pinned_data] : []),
            ];
        }

        $graphEdges = [];

        foreach ($this->edges()->oldest()->orderBy('id')->get() as $edge) {
            $graphEdges[] = ['from' => Cast::string($keysById[$edge->from_node_id]), 'to' => Cast::string($keysById[$edge->to_node_id]), 'condition' => $edge->condition];
        }

        return ['nodes' => $graphNodes, 'edges' => $graphEdges];
    }
}
