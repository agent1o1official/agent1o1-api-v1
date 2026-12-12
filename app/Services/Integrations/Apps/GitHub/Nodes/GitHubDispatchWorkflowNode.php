<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\GitHub\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'github_dispatch_workflow', category: 'github')]
class GitHubDispatchWorkflowNode extends AbstractGitHubNode
{
    public function name(): string
    {
        return 'GitHub: Run Workflow';
    }

    public function description(): string
    {
        return 'Starts a GitHub Actions workflow that has a workflow_dispatch trigger.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::External;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['repo', 'workflow', 'ref'],
            'properties' => [
                ...$this->credentialFields(),
                'repo' => Field::dynamic('Repository', 'github.repos', 'In owner/name form.', 'acme/widgets'),
                'workflow' => Field::text('Workflow', 'The workflow file name or its ID.', 'deploy.yml'),
                'ref' => Field::dynamic('Branch or tag', 'github.branches', 'The ref the workflow runs on.', dependsOn: ['repo']),
                'inputs' => Field::keyValue('Inputs', 'Values for the workflow’s inputs.'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $repo = $this->repo($config);

        $this->post($context, "/repos/{$repo}/actions/workflows/".rawurlencode(Cast::string($config['workflow'])).'/dispatches', $config, array_filter([
            'ref' => $config['ref'],
            'inputs' => ((array) ($config['inputs'] ?? [])) ?: null,
        ], fn (mixed $value): bool => $value !== null));

        return ['dispatched' => true, 'workflow' => $config['workflow'], 'ref' => $config['ref']];
    }
}
