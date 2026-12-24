<?php

declare(strict_types=1);

namespace App\Services\Workflows;

use App\Contracts\Integrations\OptionsSource;
use App\Models\Workflows\Workflow;
use App\Services\Integrations\Options\NodeOption;
use App\Services\Integrations\Options\NodeOptionsPage;
use App\Services\Integrations\Options\NodeOptionsQuery;
use Illuminate\Database\Eloquent\Builder;

/** List the workspace's published workflows for a Sub-workflow or Loop step. */
final class WorkflowOptions implements OptionsSource
{
    /**
     * Get the sources it loads.
     *
     * @return list<string>
     */
    public function sources(): array
    {
        return ['workspace.workflows'];
    }

    /** Load one page of choices. */
    public function load(string $source, NodeOptionsQuery $query): NodeOptionsPage
    {
        $workflows = Workflow::query()->where('workspace_id', $query->workspace->id)->visible()->whereNotNull('current_version_id')
            ->when($query->search, fn (Builder $workflows, string $search): Builder => $workflows->whereLike('name', '%'.addcslashes($search, '\\%_').'%'))
            ->orderBy('name')->limit(200)->get(['id', 'name', 'description']);

        return new NodeOptionsPage($workflows->map(fn (Workflow $workflow): NodeOption => new NodeOption($workflow->id, $workflow->name, $workflow->description)));
    }
}
