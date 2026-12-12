<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ZohoCliq;

use App\Exceptions\Integrations\ConnectorFailed;
use App\Services\Integrations\Credentials\CrmAccessTokens;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Options\HttpOptionsSource;
use App\Services\Integrations\Options\NodeOption;
use App\Services\Integrations\Options\NodeOptionsPage;
use App\Services\Integrations\Options\NodeOptionsQuery;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use RuntimeException;

/**
 * The channels a Zoho Cliq user can see, by unique name (what a node needs to post
 * to or read a channel). Cliq can't search them, so a search filters what came back.
 */
class ZohoCliqOptions extends HttpOptionsSource
{
    public function sources(): array
    {
        return ['zoho_cliq.channels'];
    }

    protected function appName(): string
    {
        return 'Zoho Cliq';
    }

    protected function http(NodeOptionsQuery $query): PendingRequest
    {
        return Http::withHeaders(['Authorization' => 'Zoho-oauthtoken '.$this->login($query)['token']])->acceptJson()->timeout(self::TIMEOUT_SECONDS);
    }

    public function load(string $source, NodeOptionsQuery $query): NodeOptionsPage
    {
        $channels = collect(Cast::rows($this->getJson($query, $this->login($query)['base'].'/channels', ['limit' => 200])['channels'] ?? []))
            ->filter(fn (array $channel): bool => filled($channel['unique_name'] ?? null) && $query->matches(Cast::string($channel['name'] ?? ''), Cast::string($channel['unique_name'])));

        return new NodeOptionsPage($channels->map(fn (array $channel): NodeOption => new NodeOption(Cast::string($channel['unique_name']), Cast::string($channel['name'] ?? $channel['unique_name']), $channel['description'] ?? null)));
    }

    /**
     * @return array{token: string, base: string}
     *
     * @throws ConnectorFailed
     */
    private function login(NodeOptionsQuery $query): array
    {
        try {
            return resolve(CrmAccessTokens::class)->zohoApp($query->credentialData, 'cliq');
        } catch (InvalidArgumentException|RuntimeException $exception) {
            throw new ConnectorFailed($exception->getMessage(), $exception->getCode(), $exception);
        }
    }
}
