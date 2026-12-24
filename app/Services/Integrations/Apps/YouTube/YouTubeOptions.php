<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\YouTube;

use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Options\HttpOptionsSource;
use App\Services\Integrations\Options\NodeOption;
use App\Services\Integrations\Options\NodeOptionsPage;
use App\Services\Integrations\Options\NodeOptionsQuery;

/**
 * The member's own playlists.
 */
class YouTubeOptions extends HttpOptionsSource
{
    private const string PLAYLISTS_URL = 'https://www.googleapis.com/youtube/v3/playlists';

    public function sources(): array
    {
        return ['google_youtube.playlists'];
    }

    protected function appName(): string
    {
        return 'YouTube';
    }

    public function load(string $source, NodeOptionsQuery $query): NodeOptionsPage
    {
        $body = $this->getJson($query, self::PLAYLISTS_URL, [
            'part' => 'snippet,contentDetails',
            'mine' => 'true',
            'maxResults' => 50,
            'pageToken' => $query->cursor,
        ]);

        $options = collect(Cast::rows($body['items'] ?? []))
            ->filter(fn (array $playlist): bool => isset($playlist['id']) && $query->matches(Cast::string(data_get($playlist, 'snippet.title') ?? '')))
            ->map(fn (array $playlist): NodeOption => new NodeOption(
                Cast::string($playlist['id']),
                data_get($playlist, 'snippet.title'),
                data_get($playlist, 'contentDetails.itemCount') !== null ? Cast::string(data_get($playlist, 'contentDetails.itemCount')).' videos' : null,
            ));

        return new NodeOptionsPage($options, $body['nextPageToken'] ?? null);
    }
}
