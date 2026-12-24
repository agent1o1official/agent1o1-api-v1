<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\GitHub\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use RuntimeException;

#[AsNode(type: 'github_get_file_content', category: 'github')]
class GitHubGetFileContentNode extends AbstractGitHubNode
{
    public function name(): string
    {
        return 'GitHub: Get File Content';
    }

    public function description(): string
    {
        return 'Reads a text file from a repository.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['repo', 'path'],
            'properties' => [
                ...$this->credentialFields(),
                'repo' => Field::dynamic('Repository', 'github.repos', 'In owner/name form.', 'acme/widgets'),
                'branch' => Field::dynamic('Branch', 'github.branches', 'Defaults to the default branch.', dependsOn: ['repo']),
                'path' => Field::text('File path', null, 'docs/README.md'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $repo = $this->repo($config);

        $file = $this->get($context, "/repos/{$repo}/contents/".$this->segment(Cast::string($config['path'])), $config, ['ref' => trim(Cast::string($config['branch'] ?? '')) ?: null]);

        if (($file['type'] ?? null) !== 'file') {
            throw new RuntimeException('GitHub: that path is a folder, not a file.');
        }

        if (($file['size'] ?? 0) > 0 && ($file['content'] ?? '') === '') {
            throw new RuntimeException('GitHub: the file is over 1 MB, which the contents API does not return.');
        }

        return [
            'path' => $file['path'] ?? $config['path'],
            'sha' => $file['sha'] ?? null,
            'size' => $file['size'] ?? 0,
            'content' => Cast::string(base64_decode(str_replace("\n", '', Cast::string($file['content'] ?? '')), false)),
            'url' => $file['html_url'] ?? null,
            'download_url' => $file['download_url'] ?? null,
        ];
    }
}
