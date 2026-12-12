<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\GitHub\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'github_get_user', category: 'github')]
class GitHubGetUserNode extends AbstractGitHubNode
{
    public function name(): string
    {
        return 'GitHub: Get User';
    }

    public function description(): string
    {
        return 'Reads a GitHub person or organization. Leave the name empty for the connected account.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => [],
            'properties' => [
                ...$this->credentialFields(),
                'username' => Field::text('Username', 'Leave empty for the connected account.', 'octocat'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $username = trim(Cast::string($config['username'] ?? '')) ?: null;

        return $this->get($context, $username === null ? '/user' : '/users/'.rawurlencode($username), $config);
    }
}
