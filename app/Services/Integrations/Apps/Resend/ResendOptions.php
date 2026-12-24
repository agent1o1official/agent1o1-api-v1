<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Resend;

use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Options\HttpOptionsSource;
use App\Services\Integrations\Options\NodeOption;
use App\Services\Integrations\Options\NodeOptionsPage;
use App\Services\Integrations\Options\NodeOptionsQuery;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * The account's audiences and sending domains. Resend takes the key as a bearer
 * token and can't search, so a search filters the list.
 */
class ResendOptions extends HttpOptionsSource
{
    private const string API = 'https://api.resend.com';

    public function sources(): array
    {
        return ['resend.audiences', 'resend.domains'];
    }

    protected function appName(): string
    {
        return 'Resend';
    }

    protected function http(NodeOptionsQuery $query): PendingRequest
    {
        return Http::withToken(Cast::string($query->token))->acceptJson()->timeout(self::TIMEOUT_SECONDS);
    }

    public function load(string $source, NodeOptionsQuery $query): NodeOptionsPage
    {
        $domains = $source === 'resend.domains';
        $items = collect(Cast::rows($this->getJson($query, self::API.($domains ? '/domains' : '/audiences'))['data'] ?? []))
            ->filter(fn (array $item): bool => isset($item['id']) && $query->matches(Cast::string($item['name'] ?? '')));

        return new NodeOptionsPage($items->map(fn (array $item): NodeOption => new NodeOption(Cast::string($item['id']), $item['name'] ?? null, $domains ? ($item['status'] ?? null) : null)));
    }
}
