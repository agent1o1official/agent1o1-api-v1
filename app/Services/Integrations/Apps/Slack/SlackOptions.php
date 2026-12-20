<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Slack;

use App\Exceptions\Integrations\ConnectorFailed;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Options\HttpOptionsSource;
use App\Services\Integrations\Options\NodeOption;
use App\Services\Integrations\Options\NodeOptionsPage;
use App\Services\Integrations\Options\NodeOptionsQuery;

/**
 * Slack channels and members. Slack's list APIs can't search, so a search
 * filters the fetched page.
 */
class SlackOptions extends HttpOptionsSource
{
    private const string BASE_URL = 'https://slack.com/api/';

    private const int PAGE_SIZE = 200;

    public function sources(): array
    {
        return ['slack.channels', 'slack.users'];
    }

    protected function appName(): string
    {
        return 'Slack';
    }

    public function load(string $source, NodeOptionsQuery $query): NodeOptionsPage
    {
        return $source === 'slack.users' ? $this->users($query) : $this->channels($query);
    }

    private function channels(NodeOptionsQuery $query): NodeOptionsPage
    {
        $body = $this->slack($query, 'conversations.list', [
            'types' => 'public_channel,private_channel',
            'exclude_archived' => 'true',
            'limit' => self::PAGE_SIZE,
            'cursor' => $query->cursor,
        ]);

        $options = collect(Cast::rows($body['channels'] ?? []))
            ->filter(fn (array $channel): bool => isset($channel['id']) && $query->matches(Cast::string($channel['name'] ?? '')))
            ->map(fn (array $channel): NodeOption => new NodeOption(
                Cast::string($channel['id']),
                '#'.Cast::string($channel['name'] ?? $channel['id']),
                ($channel['is_private'] ?? false) ? 'Private channel' : null,
            ));

        return new NodeOptionsPage($options, data_get($body, 'response_metadata.next_cursor'));
    }

    private function users(NodeOptionsQuery $query): NodeOptionsPage
    {
        $body = $this->slack($query, 'users.list', ['limit' => self::PAGE_SIZE, 'cursor' => $query->cursor]);

        $options = collect(Cast::rows($body['members'] ?? []))
            ->filter(fn (array $member): bool => isset($member['id'])
                && ! ($member['deleted'] ?? false)
                && ! ($member['is_bot'] ?? false)
                && $member['id'] !== 'USLACKBOT')
            ->filter(fn (array $member): bool => $query->matches(
                Cast::string($member['real_name'] ?? ''),
                Cast::string($member['name'] ?? ''),
                Cast::string(data_get($member, 'profile.email') ?? ''),
            ))
            ->map(fn (array $member): NodeOption => new NodeOption(
                Cast::string($member['id']),
                $member['real_name'] ?? $member['name'] ?? null,
                isset($member['name']) ? '@'.Cast::string($member['name']) : null,
            ));

        return new NodeOptionsPage($options, data_get($body, 'response_metadata.next_cursor'));
    }

    /**
     * Slack answers 200 even on failure, with `ok: false` + an error code.
     *
     * @param  array<string, mixed>  $params
     *
     * @return array<string, mixed>
     *
     * @throws ConnectorFailed
     */
    private function slack(NodeOptionsQuery $query, string $method, array $params): array
    {
        $body = $this->getJson($query, self::BASE_URL.$method, $params);

        if (($body['ok'] ?? false) === true) {
            return $body;
        }

        $error = Cast::string($body['error'] ?? 'unknown_error');
        $this->logFailure(['method' => $method, 'error' => $error]);

        throw new ConnectorFailed(match ($error) {
            'invalid_auth', 'not_authed', 'token_revoked', 'token_expired', 'account_inactive' => 'Slack rejected the connected account. Reconnect it in Apps.',
            'missing_scope' => 'The connected Slack account is missing a permission this list needs. Reconnect it in Apps.',
            'ratelimited' => 'Slack is rate limiting requests. Try again in a moment.',
            default => 'Couldn\'t load options from Slack.',
        });
    }
}
