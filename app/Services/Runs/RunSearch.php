<?php

declare(strict_types=1);

namespace App\Services\Runs;

use App\Models\Runs\Run;
use App\Models\Workspaces\Workspace;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Find runs by the name of their workflow or agent, deleted ones included, or by their own id.
 *
 * Read straight from the tables, since runs sit below workflows and agents.
 */
final readonly class RunSearch
{
    /**
     * Keep the workspace's runs that match the search.
     *
     * @param  Builder<Run>  $query
     *
     * @return Builder<Run>
     */
    public function apply(Builder $query, Workspace $workspace, string $search): Builder
    {
        $workflowIds = $this->idsNamed('workflows', $workspace, $search);
        $agentIds = $this->idsNamed('agents', $workspace, $search);

        return $query->where(fn (Builder $match): Builder => $match
            ->whereIn('workflow_id', $workflowIds)
            ->orWhereIn('agent_context->agent_id', $agentIds)
            ->when(Str::isUuid($search), fn (Builder $match): Builder => $match->orWhere('id', $search)));
    }

    /**
     * Get the ids of a table's rows whose name contains the search.
     *
     * @return Collection<int, mixed>
     */
    private function idsNamed(string $table, Workspace $workspace, string $search): Collection
    {
        return DB::table($table)->where('workspace_id', $workspace->id)->whereLike('name', '%'.addcslashes($search, '\\%_').'%')->pluck('id');
    }
}
