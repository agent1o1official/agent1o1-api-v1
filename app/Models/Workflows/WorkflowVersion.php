<?php

declare(strict_types=1);

namespace App\Models\Workflows;

use App\Models\Auth\User;
use App\Models\Runs\Run;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A published snapshot of a workflow's graph that runs pin to, so editing the draft never changes a run in flight.
 *
 * @phpstan-import-type Graph from Workflow
 *
 * @property Graph $graph
 * @property ?Graph $editor_graph
 * @property-read Workflow $workflow
 * @property-read ?User $publisher
 */
#[Fillable(['workflow_id', 'version', 'graph', 'editor_graph', 'notes', 'published_by'])]
class WorkflowVersion extends Model
{
    use HasUuids;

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
     * Get who published it.
     *
     * @return BelongsTo<User, $this>
     */
    public function publisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }

    /**
     * Get the runs of it.
     *
     * @return HasMany<Run, $this>
     */
    public function runs(): HasMany
    {
        return $this->hasMany(Run::class);
    }

    /**
     * Get the graph to show on the canvas and restore into the draft, with positions.
     *
     * @return Graph
     */
    public function editorGraph(): array
    {
        return $this->editor_graph ?? $this->graph;
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'graph' => 'array',
            'editor_graph' => 'array',
            'version' => 'integer',
        ];
    }
}
