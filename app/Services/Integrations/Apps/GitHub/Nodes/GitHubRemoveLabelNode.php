<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\GitHub\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'github_remove_label', category: 'github')]
class GitHubRemoveLabelNode extends AbstractGitHubNode
{
    public function name(): string
    {
        return 'GitHub: Remove Label';
    }

    public function description(): string
    {
        return 'Removes one label from an issue or pull request.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['repo', 'issue_number', 'label'],
            'properties' => [
                ...$this->credentialFields(),
                'repo' => Field::dynamic('Repository', 'github.repos', 'In owner/name form.', 'acme/widgets'),
                'issue_number' => Field::dynamic('Issue or pull request', 'github.issues', dependsOn: ['repo'], type: 'integer'),
                'label' => Field::dynamic('Label', 'github.labels', dependsOn: ['repo']),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $repo = $this->repo($config);

        $this->delete($context, "/repos/{$repo}/issues/".Cast::string($config['issue_number']).'/labels/'.rawurlencode(Cast::string($config['label'])), $config);

        return ['removed' => true, 'label' => $config['label']];
    }
}
