<?php

declare(strict_types=1);

namespace App\Services\Workflows;

use App\Contracts\Integrations\ReportsCredentialUse;
use App\Exceptions\Integrations\ConnectorFailed;
use App\Models\Auth\User;
use App\Models\Integrations\ConnectorCredential;
use App\Models\Triggers\Trigger;
use App\Models\Workflows\Workflow;
use App\Models\Workflows\WorkflowNode;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Database\Eloquent\Builder;

/**
 * Report the workflows with steps that pin a connected account.
 *
 * @phpstan-import-type Graph from Workflow
 */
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

        foreach ($this->triggers($credential)->get() as $trigger) {
            $counts[$trigger->target_id] = Cast::int($counts->get($trigger->target_id, 0)) + 1;
        }

        return array_values(Workflow::query()->whereKey($counts->keys())->orderBy('name')->get(['id', 'name'])
            ->map(fn (Workflow $workflow): array => ['id' => $workflow->id, 'name' => $workflow->name, 'count' => Cast::int($counts->get($workflow->id, 0))])->all());
    }

    /**
     * Point the draft steps and each workflow's published graph at another account.
     *
     * Only the current version changes: older versions are history, and going back to one is deliberate. The
     * live triggers that poll with the account move too, once the person who set each up may use the replacement.
     *
     * @throws ConnectorFailed
     */
    public function move(ConnectorCredential $from, ConnectorCredential $to): int
    {
        $triggers = $this->triggers($from)->get();

        foreach ($triggers as $trigger) {
            $owner = $trigger->actingUser();

            if ($owner instanceof User && ! $to->isVisibleTo($trigger->workspace, $owner)) {
                throw new ConnectorFailed('A polling trigger runs as someone who can not use the replacement account. Pick a shared account.');
            }
        }

        $nodes = WorkflowNode::query()->whereIn('workflow_id', Workflow::query()->where('workspace_id', $from->workspace_id)->select('id'))
            ->where('config->credential_id', $from->id)->get()
            ->each(fn (WorkflowNode $node): bool => $node->update(['config' => [...$node->config ?? [], 'credential_id' => $to->id]]));

        $workflowIds = $nodes->map(fn (WorkflowNode $node): string => $node->workflow_id)->all();

        Workflow::query()->where('workspace_id', $from->workspace_id)->whereNotNull('current_version_id')->with('currentVersion')
            ->each(function (Workflow $workflow) use ($from, $to, &$workflowIds): void {
                $version = $workflow->currentVersion;

                if ($version === null) {
                    return;
                }

                $graph = $this->repoint($version->graph, $from->id, $to->id);
                $editorGraph = $version->editor_graph === null ? null : $this->repoint($version->editor_graph, $from->id, $to->id);

                if ($graph !== $version->graph || $editorGraph !== $version->editor_graph) {
                    $version->forceFill(['graph' => $graph, 'editor_graph' => $editorGraph])->save();
                    $workflowIds[] = $workflow->id;
                }
            });

        foreach ($triggers as $trigger) {
            $trigger->update(['credential_id' => $to->id]);
            $workflowIds[] = $trigger->target_id;
        }

        return count(array_unique($workflowIds));
    }

    /**
     * Query the workspace's Playbook triggers that poll with the account.
     *
     * @return Builder<Trigger>
     */
    private function triggers(ConnectorCredential $credential): Builder
    {
        return Trigger::query()->where('workspace_id', $credential->workspace_id)->where('target_type', 'workflow')->where('credential_id', $credential->id);
    }

    /**
     * Point a graph's steps that pin one account at another.
     *
     * @param  Graph  $graph
     *
     * @return Graph
     */
    private function repoint(array $graph, string $fromId, string $toId): array
    {
        $graph['nodes'] = array_map(
            fn (array $node): array => ($node['config']['credential_id'] ?? null) === $fromId ? [...$node, 'config' => [...$node['config'], 'credential_id' => $toId]] : $node,
            $graph['nodes'],
        );

        return $graph;
    }
}
