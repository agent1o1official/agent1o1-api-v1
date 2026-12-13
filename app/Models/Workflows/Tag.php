<?php

declare(strict_types=1);

namespace App\Models\Workflows;

use App\Models\Workspaces\Workspace;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** A coloured label a workspace puts on its workflows and agents. */
#[Fillable(['workspace_id', 'name', 'color'])]
class Tag extends Model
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
     * Get the workflows it labels.
     *
     * @return BelongsToMany<Workflow, $this>
     */
    public function workflows(): BelongsToMany
    {
        return $this->belongsToMany(Workflow::class, 'tag_workflow');
    }
}
