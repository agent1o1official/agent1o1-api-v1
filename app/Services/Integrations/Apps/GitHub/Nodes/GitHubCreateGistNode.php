<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\GitHub\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'github_create_gist', category: 'github')]
class GitHubCreateGistNode extends AbstractGitHubNode
{
    public function name(): string
    {
        return 'GitHub: Create Gist';
    }

    public function description(): string
    {
        return 'Creates a gist with one file.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['filename', 'content'],
            'properties' => [
                ...$this->credentialFields(),
                'filename' => Field::text('File name', null, 'notes.md'),
                'content' => Field::textarea('File content'),
                'description' => Field::text('Description'),
                'public' => Field::boolean('Public', 'Anyone can find a public gist. A secret one is reachable only by its link.'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $gist = $this->post($context, '/gists', $config, [
            'description' => trim(Cast::string($config['description'] ?? '')) ?: null,
            'public' => (bool) ($config['public'] ?? false),
            'files' => [trim(Cast::string($config['filename'])) => ['content' => Cast::string($config['content'])]],
        ]);

        return ['id' => $gist['id'] ?? null, 'url' => $gist['html_url'] ?? null];
    }
}
