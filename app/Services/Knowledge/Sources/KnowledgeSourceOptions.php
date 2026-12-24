<?php

declare(strict_types=1);

namespace App\Services\Knowledge\Sources;

use App\Enums\Knowledge\KnowledgeSourceType;
use App\Models\Auth\User;
use App\Models\Integrations\ConnectorCredential;
use App\Models\Workspaces\Workspace;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** List what a source of each kind can read, for the picker: Drive folders, Gmail labels, Outlook folders, repositories, channels. */
final readonly class KnowledgeSourceOptions
{
    private const int MAX_OPTIONS = 100;

    public function __construct(
        private NodeReader $reader,
    ) {}

    /**
     * List the choices, matching a search.
     *
     * @return list<array{value: string, label: string, hint: ?string}>
     */
    public function for(KnowledgeSourceType $type, Workspace $workspace, User $user, ConnectorCredential $credential, ?string $search = null): array
    {
        $read = fn (string $node, array $config = []): array => $this->reader->read($node, $workspace->id, $user->id, $credential, array_filter($config, is_string(...), ARRAY_FILTER_USE_KEY));
        $search = trim((string) $search);

        /** @var Collection<array-key, array{value: string, label: string, hint: ?string}> $options */
        $options = match ($type) {
            KnowledgeSourceType::GoogleDrive => collect(Cast::rows($read('google_drive_list_files', [
                'query' => implode(' and ', array_filter(["mimeType = 'application/vnd.google-apps.folder'", 'trashed = false', $search !== '' ? "name contains '".str_replace(['\\', "'"], ['', "\\'"], $search)."'" : null])),
                'page_size' => self::MAX_OPTIONS,
            ])['files'] ?? []))->map(fn (array $folder): array => $this->option(Cast::string($folder['id'] ?? ''), Cast::string($folder['name'] ?? '') ?: 'Untitled folder')),
            KnowledgeSourceType::Gmail => collect(Cast::rows($read('gmail_list_labels')['labels'] ?? []))
                ->filter(fn (array $label): bool => ($label['type'] ?? '') === 'user' || ($label['id'] ?? '') === 'INBOX')
                ->map(fn (array $label): array => $this->option(Cast::string($label['name'] ?? ''), ($label['id'] ?? '') === 'INBOX' ? 'Inbox' : Cast::string($label['name'] ?? ''))),
            KnowledgeSourceType::Outlook => collect(Cast::rows($read('outlook_list_folders')['folders'] ?? []))
                ->map(fn (array $folder): array => $this->option(Cast::string($folder['id'] ?? ''), Cast::string($folder['name'] ?? ''), Cast::int($folder['total'] ?? 0).' messages')),
            KnowledgeSourceType::GitHub => collect(Cast::rows($read('github_list_repos', ['per_page' => self::MAX_OPTIONS])['repos'] ?? []))
                ->map(fn (array $repo): array => $this->option(Cast::string($repo['full_name'] ?? ''), Cast::string($repo['full_name'] ?? ''), isset($repo['description']) ? Str::limit(Cast::string($repo['description']), 80) : null)),
            KnowledgeSourceType::Slack => collect(Cast::rows($read('slack_list_channels', ['types' => 'public_channel,private_channel', 'limit' => 200])['channels'] ?? []))
                ->reject(fn (array $channel): bool => (bool) ($channel['is_archived'] ?? false))
                ->map(fn (array $channel): array => $this->option(Cast::string($channel['id'] ?? ''), '#'.Cast::string($channel['name'] ?? ''), isset($channel['num_members']) ? Cast::int($channel['num_members']).' members' : null)),
            KnowledgeSourceType::Url => collect(),
        };

        return $this->matching(array_values($options->all()), $type === KnowledgeSourceType::GoogleDrive ? '' : $search);
    }

    /**
     * Keep the choices matching a search, sorted by name.
     *
     * @param  list<array{value: string, label: string, hint: ?string}>  $options
     *
     * @return list<array{value: string, label: string, hint: ?string}>
     */
    private function matching(array $options, string $search): array
    {
        if ($search !== '') {
            $options = array_values(array_filter($options, fn (array $option): bool => Str::contains(Str::lower($option['label']), Str::lower($search))));
        }

        usort($options, fn (array $a, array $b): int => Str::lower($a['label']) <=> Str::lower($b['label']));

        return array_slice($options, 0, self::MAX_OPTIONS);
    }

    /**
     * Make one choice.
     *
     * @return array{value: string, label: string, hint: ?string}
     */
    private function option(string $value, string $label, ?string $hint = null): array
    {
        return ['value' => $value, 'label' => $label, 'hint' => $hint];
    }
}
