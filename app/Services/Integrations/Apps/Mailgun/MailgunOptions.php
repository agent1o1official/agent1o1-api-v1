<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Mailgun;

use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Options\HttpOptionsSource;
use App\Services\Integrations\Options\NodeOption;
use App\Services\Integrations\Options\NodeOptionsPage;
use App\Services\Integrations\Options\NodeOptionsQuery;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * The account's mailing lists and the sending domain's stored templates. Mailgun
 * takes the key as basic auth and lives on a US or EU host (the connection says
 * which); it can't search, so a search filters the first page.
 */
class MailgunOptions extends HttpOptionsSource
{
    private const int PAGE_SIZE = 100;

    public function sources(): array
    {
        return ['mailgun.lists', 'mailgun.templates'];
    }

    protected function appName(): string
    {
        return 'Mailgun';
    }

    protected function http(NodeOptionsQuery $query): PendingRequest
    {
        return Http::withBasicAuth('api', Cast::string($query->token))->acceptJson()->timeout(self::TIMEOUT_SECONDS);
    }

    public function load(string $source, NodeOptionsQuery $query): NodeOptionsPage
    {
        $host = strtolower(Cast::string($query->credentialData['region'] ?? '')) === 'eu' ? 'api.eu.mailgun.net' : 'api.mailgun.net';

        if ($source === 'mailgun.templates') {
            $domain = strtolower(trim(Cast::string(($query->config['domain'] ?? '') !== '' ? $query->config['domain'] : ($query->credentialData['domain'] ?? ''))));

            if (preg_match('/^[a-z0-9]([a-z0-9.-]*[a-z0-9])?$/', $domain) !== 1) {
                return new NodeOptionsPage([]);
            }

            $items = collect(Cast::rows($this->getJson($query, "https://{$host}/v3/{$domain}/templates", ['limit' => self::PAGE_SIZE])['items'] ?? []))
                ->filter(fn (array $item): bool => isset($item['name']) && $query->matches(Cast::string($item['name'])));

            return new NodeOptionsPage($items->map(fn (array $item): NodeOption => new NodeOption(Cast::string($item['name']), Cast::string($item['name']), $item['description'] ?? null)));
        }

        $items = collect(Cast::rows($this->getJson($query, "https://{$host}/v3/lists/pages", ['limit' => self::PAGE_SIZE])['items'] ?? []))
            ->filter(fn (array $item): bool => isset($item['address']) && $query->matches(Cast::string($item['address']), Cast::string($item['name'] ?? '')));

        return new NodeOptionsPage($items->map(fn (array $item): NodeOption => new NodeOption(Cast::string($item['address']), Cast::string($item['name'] ?? '') !== '' ? Cast::string($item['name']) : Cast::string($item['address']), isset($item['members_count']) ? Cast::string($item['members_count']).' members' : null)));
    }
}
