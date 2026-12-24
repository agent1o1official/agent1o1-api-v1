<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\GitHub\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use RuntimeException;

#[AsNode(type: 'github_create_or_update_file', category: 'github')]
class GitHubCreateOrUpdateFileNode extends AbstractGitHubNode
{
    public function name(): string
    {
        return 'GitHub: Create or Update File';
    }

    public function description(): string
    {
        return 'Commits a text file to a repository: makes it, or replaces it if it exists.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['repo', 'path', 'content', 'message'],
            'properties' => [
                ...$this->credentialFields(),
                'repo' => Field::dynamic('Repository', 'github.repos', 'In owner/name form.', 'acme/widgets'),
                'branch' => Field::dynamic('Branch', 'github.branches', 'Defaults to the default branch.', dependsOn: ['repo']),
                'path' => Field::text('File path', null, 'docs/README.md'),
                'content' => Field::textarea('File content', 'The text the file holds.'),
                'message' => Field::text('Commit message', null, 'Update README'),
                'sha' => Field::advanced(Field::text('File SHA', 'Found automatically. Set only to update a specific version.')),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $repo = $this->repo($config);

        $path = $this->segment(Cast::string($config['path']));
        $branch = trim(Cast::string($config['branch'] ?? '')) ?: null;
        $sha = trim(Cast::string($config['sha'] ?? '')) ?: null;

        if ($sha === null) {
            try {
                $sha = $this->get($context, "/repos/{$repo}/contents/{$path}", $config, ['ref' => $branch])['sha'] ?? null;
            } catch (RuntimeException $exception) {
                // A file that is not there yet is created; any other error is real.
                if (! str_contains($exception->getMessage(), 'Not Found')) {
                    throw $exception;
                }
            }
        }

        $result = $this->put($context, "/repos/{$repo}/contents/{$path}", $config, [
            'message' => $config['message'],
            'content' => base64_encode(Cast::string($config['content'])),
            'branch' => $branch,
            'sha' => $sha,
        ]);

        return [
            'path' => data_get($result, 'content.path') ?? data_get($config, 'path'),
            'sha' => data_get($result, 'content.sha'),
            'url' => data_get($result, 'content.html_url'),
            'commit_sha' => data_get($result, 'commit.sha'),
            'commit_url' => data_get($result, 'commit.html_url'),
            'created' => $sha === null,
        ];
    }
}
