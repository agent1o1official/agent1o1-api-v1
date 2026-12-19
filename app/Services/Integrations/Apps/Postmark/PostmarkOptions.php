<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Postmark;

use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Options\HttpOptionsSource;
use App\Services\Integrations\Options\NodeOption;
use App\Services\Integrations\Options\NodeOptionsPage;
use App\Services\Integrations\Options\NodeOptionsQuery;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * The server's message streams and templates. Postmark takes the server token in
 * a header and pages by offset; it can't search, so a search filters the page.
 */
class PostmarkOptions extends HttpOptionsSource
{
    private const string API = 'https://api.postmarkapp.com';

    private const int PAGE_SIZE = 100;

    public function sources(): array
    {
        return ['postmark.streams', 'postmark.templates'];
    }

    protected function appName(): string
    {
        return 'Postmark';
    }

    protected function http(NodeOptionsQuery $query): PendingRequest
    {
        return Http::withHeaders(['X-Postmark-Server-Token' => Cast::string($query->token)])->acceptJson()->timeout(self::TIMEOUT_SECONDS);
    }

    public function load(string $source, NodeOptionsQuery $query): NodeOptionsPage
    {
        if ($source === 'postmark.streams') {
            $streams = collect(Cast::rows($this->getJson($query, self::API.'/message-streams')['MessageStreams'] ?? []))
                ->filter(fn (array $stream): bool => isset($stream['ID']) && empty($stream['ArchivedAt']) && $query->matches(Cast::string($stream['Name'] ?? ''), Cast::string($stream['ID'])));

            return new NodeOptionsPage($streams->map(fn (array $stream): NodeOption => new NodeOption(Cast::string($stream['ID']), $stream['Name'] ?? $stream['ID'], $stream['MessageStreamType'] ?? null)));
        }

        $offset = max(0, $this->intCursor($query, 0));
        $body = $this->getJson($query, self::API.'/templates', ['count' => self::PAGE_SIZE, 'offset' => $offset, 'TemplateType' => 'Standard']);
        $items = array_values(array_filter((array) ($body['Templates'] ?? []), fn (mixed $item): bool => is_array($item) && isset($item['TemplateId'])));

        return new NodeOptionsPage(
            collect($items)->filter(fn (array $item): bool => $query->matches(Cast::string($item['Name'] ?? ''), Cast::string($item['Alias'] ?? '')))
                ->map(fn (array $item): NodeOption => new NodeOption(Cast::string($item['Alias'] ?? $item['TemplateId']), $item['Name'] ?? null, $item['Alias'] ?? null)),
            $offset + count($items) < Cast::int($body['TotalCount'] ?? 0) ? Cast::string($offset + self::PAGE_SIZE) : null,
        );
    }
}
