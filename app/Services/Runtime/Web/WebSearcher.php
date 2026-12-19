<?php

declare(strict_types=1);

namespace App\Services\Runtime\Web;

use App\Services\Integrations\Nodes\Cast;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;

/** Search the web with the platform's own search key, for models whose provider has no search of its own. */
final class WebSearcher
{
    private const string URL = 'https://api.tavily.com/search';

    /** Determine whether the platform has a search key. */
    public static function isAvailable(): bool
    {
        return filled(config('services.tavily.key'));
    }

    /**
     * Search.
     *
     * @return list<array{title: string, url: string, content: string}>
     *
     * @throws ConnectionException
     * @throws RequestException
     */
    public function search(string $query, bool $news): array
    {
        $body = Http::withToken(config()->string('services.tavily.key'))->timeout(30)->acceptJson()
            ->post(self::URL, ['query' => mb_substr($query, 0, 400), 'topic' => $news ? 'news' : 'general', 'max_results' => 8])->throw()->json('results');

        return array_values(array_map(
            fn (array $result): array => ['title' => trim(Cast::string($result['title'] ?? '')), 'url' => Cast::string($result['url']), 'content' => trim(Cast::string($result['content'] ?? ''))],
            array_filter(Cast::rows($body), fn (array $result): bool => filled($result['url'] ?? null)),
        ));
    }
}
