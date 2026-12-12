<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\SendGrid;

use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Options\HttpOptionsSource;
use App\Services\Integrations\Options\NodeOption;
use App\Services\Integrations\Options\NodeOptionsPage;
use App\Services\Integrations\Options\NodeOptionsQuery;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * The account's marketing lists, dynamic templates and verified senders.
 * SendGrid takes the key as a bearer token and can't search, so one page is
 * fetched and a search filters it.
 */
class SendGridOptions extends HttpOptionsSource
{
    private const string API = 'https://api.sendgrid.com/v3';

    public function sources(): array
    {
        return ['sendgrid.lists', 'sendgrid.templates', 'sendgrid.senders'];
    }

    protected function appName(): string
    {
        return 'SendGrid';
    }

    protected function http(NodeOptionsQuery $query): PendingRequest
    {
        return Http::withToken(Cast::string($query->token))->acceptJson()->timeout(self::TIMEOUT_SECONDS);
    }

    public function load(string $source, NodeOptionsQuery $query): NodeOptionsPage
    {
        if ($source === 'sendgrid.senders') {
            $senders = collect(Cast::rows($this->getJson($query, self::API.'/verified_senders')['results'] ?? []))
                ->filter(fn (array $sender): bool => isset($sender['from_email']) && ($sender['verified'] ?? true) && $query->matches(Cast::string($sender['from_name'] ?? ''), Cast::string($sender['from_email'])));

            return new NodeOptionsPage($senders->map(fn (array $sender): NodeOption => new NodeOption(Cast::string($sender['from_email']), Cast::string($sender['from_email']), $sender['from_name'] ?? null)));
        }

        $templates = $source === 'sendgrid.templates';
        $body = $this->getJson($query, self::API.($templates ? '/templates' : '/marketing/lists'), $templates ? ['generations' => 'dynamic', 'page_size' => 200] : ['page_size' => 1000]);
        $items = collect(Cast::rows($body['result'] ?? $body['templates'] ?? []))
            ->filter(fn (array $item): bool => isset($item['id']) && $query->matches(Cast::string($item['name'] ?? '')));

        return new NodeOptionsPage($items->map(fn (array $item): NodeOption => new NodeOption(Cast::string($item['id']), $item['name'] ?? null, isset($item['contact_count']) ? Cast::string($item['contact_count']).' contacts' : null)));
    }
}
