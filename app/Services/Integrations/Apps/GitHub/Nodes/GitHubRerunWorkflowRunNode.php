<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\GitHub\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'github_rerun_workflow_run', category: 'github')]
class GitHubRerunWorkflowRunNode extends AbstractGitHubNode
{
    public function name(): string
    {
        return 'GitHub: Re-run Workflow Run';
    }

    public function description(): string
    {
        return 'Runs a finished workflow run again.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::External;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['repo', 'run_id'],
            'properties' => [
                ...$this->credentialFields(),
                'repo' => Field::dynamic('Repository', 'github.repos', 'In owner/name form.', 'acme/widgets'),
                'run_id' => Field::integer('Run ID', 'The "id" of the run, from List Workflow Runs.', null, 1),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $repo = $this->repo($config);

        $this->post($context, "/repos/{$repo}/actions/runs/".Cast::string($config['run_id']).'/rerun', $config);

        return ['rerun' => true, 'run_id' => $config['run_id']];
    }
}
