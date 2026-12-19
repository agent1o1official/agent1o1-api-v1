<?php

declare(strict_types=1);

namespace App\Services\Workflows;

use App\Contracts\Integrations\ReportsCredentialUse;
use App\Models\Integrations\ConnectorCredential;
use App\Models\Workflows\Workflow;
use App\Models\Workflows\WorkflowNode;
use App\Services\Integrations\Nodes\Cast;

/** Report the workflows with steps that pin a connected account. */
final readonly class WorkflowCredentialUse implements ReportsCredentialUse
{
    /** Get the key its list is shown under. */
    public function key(): string
    {
        return 'workflows';
    }

    /**
     * List the workflows and how many of their steps pin the account.
     *
     * @return list<array{id: string, name: string, count: int}>
     */
    public function uses(ConnectorCredential $credential): array
    {
        $counts = WorkflowNode::query()->whereIn('workflow_id', Workflow::query()->where('workspace_id', $credential->workspace_id)->select('id'))
            ->where('config->credential_id', $credential->id)->selectRaw('workflow_id, count(*) as steps')->groupBy('workflow_id')->pluck('steps', 'workflow_id');

        return array_values(Workflow::query()->whereKey($counts->keys())->orderBy('name')->get(['id', 'name'])
            ->map(fn (Workflow $workflow): array => ['id' => $workflow->id, 'name' => $workflow->name, 'count' => Cast::int($counts->get($workflow->id, 0))])->all());
    }
}
