<?php

declare(strict_types=1);

namespace App\Services\Knowledge\Sources\Readers;

use App\Contracts\Knowledge\KnowledgeReader;
use App\Data\Knowledge\KnowledgeBatch;
use App\Data\Knowledge\KnowledgeDocument;
use App\Models\Knowledge\KnowledgeSource;
use App\Services\Integrations\Nodes\Cast;

/** Read a repository's issues and pull requests, newest first. */
final class GitHubReader implements KnowledgeReader
{
    use ReadsThroughNodes;

    public function configRules(): array
    {
        return ['config.repo' => ['required', 'string', 'max:200', 'regex:/^[A-Za-z0-9_.-]+\/[A-Za-z0-9_.-]+$/']];
    }

    /** Read the latest issues. */
    public function read(KnowledgeSource $source, int $limit): KnowledgeBatch
    {
        $issues = Cast::rows($this->node($source, 'github_list_issues', ['repo' => $source->config['repo'] ?? '', 'state' => 'all', 'per_page' => $limit])['issues'] ?? []);

        return new KnowledgeBatch(array_map(fn (array $issue): KnowledgeDocument => new KnowledgeDocument(
            Cast::string($issue['number'] ?? ''),
            (isset($issue['pull_request']) ? 'PR' : 'Issue').' #'.Cast::string($issue['number'] ?? '').': '.Cast::string($issue['title'] ?? ''),
            'State: '.(Cast::string($issue['state'] ?? '') ?: 'unknown').'. Opened by '.(Cast::string(data_get($issue, 'user.login')) ?: 'someone').".\n\n".Cast::string($issue['body'] ?? ''),
            Cast::string($issue['html_url'] ?? '') ?: null,
        ), $issues));
    }
}
