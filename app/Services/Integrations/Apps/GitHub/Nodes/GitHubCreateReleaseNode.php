<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\GitHub\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'github_create_release', category: 'github')]
class GitHubCreateReleaseNode extends AbstractGitHubNode
{
    public function name(): string
    {
        return 'GitHub: Create Release';
    }

    public function description(): string
    {
        return 'Publishes a release for a tag.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::External;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['repo', 'tag_name'],
            'properties' => [
                ...$this->credentialFields(),
                'repo' => Field::dynamic('Repository', 'github.repos', 'In owner/name form.', 'acme/widgets'),
                'tag_name' => Field::text('Tag', 'Made from the target below if it does not exist.', 'v1.2.0'),
                'name' => Field::text('Release title', 'Defaults to the tag.'),
                'body' => Field::textarea('Release notes', 'Markdown supported.'),
                'target' => Field::dynamic('Target branch', 'github.branches', 'Where a new tag is made. Defaults to the default branch.', dependsOn: ['repo']),
                'generate_notes' => Field::boolean('Write the notes automatically', 'GitHub lists the changes since the last release.'),
                'draft' => Field::boolean('Save as draft'),
                'prerelease' => Field::boolean('Mark as pre-release'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $repo = $this->repo($config);

        return $this->post($context, "/repos/{$repo}/releases", $config, [
            'tag_name' => trim(Cast::string($config['tag_name'])),
            'target_commitish' => trim(Cast::string($config['target'] ?? '')) ?: null,
            'name' => trim(Cast::string($config['name'] ?? '')) ?: null,
            'body' => trim(Cast::string($config['body'] ?? '')) ?: null,
            'generate_release_notes' => ($config['generate_notes'] ?? false) ? true : null,
            'draft' => ($config['draft'] ?? false) ? true : null,
            'prerelease' => ($config['prerelease'] ?? false) ? true : null,
        ]);
    }
}
