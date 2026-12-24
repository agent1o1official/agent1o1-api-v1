<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ZohoCampaigns;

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
 * The mailing lists of a Zoho Campaigns account, a page at a time (`fromindex` and
 * `range`). Campaigns can't search them, so a search filters the page.
 */
class ZohoCampaignsOptions extends HttpOptionsSource
{
    private const int PAGE_SIZE = 100;

    public function sources(): array
    {
        return ['zoho_campaigns.lists'];
    }

    protected function appName(): string
    {
        return 'Zoho Campaigns';
    }

    protected function http(NodeOptionsQuery $query): PendingRequest
    {
        return Http::withHeaders(['Authorization' => 'Zoho-oauthtoken '.$this->login($query)['token']])->acceptJson()->timeout(self::TIMEOUT_SECONDS);
    }

    public function load(string $source, NodeOptionsQuery $query): NodeOptionsPage
    {
        $start = max(1, Cast::int($query->cursor ?? 1));
        $body = $this->getJson($query, $this->login($query)['base'].'/getmailinglists', ['resfmt' => 'JSON', 'sort' => 'desc', 'fromindex' => $start, 'range' => self::PAGE_SIZE]);

        $rows = array_values(array_filter((array) ($body['list_of_details'] ?? []), fn (mixed $row): bool => is_array($row) && isset($row['listkey'])));
        $lists = collect($rows)->filter(fn (array $row): bool => $query->matches(Cast::string($row['listname'] ?? '')));

        return new NodeOptionsPage(
            $lists->map(fn (array $row): NodeOption => new NodeOption(Cast::string($row['listkey']), Cast::string($row['listname'] ?? $row['listkey']), isset($row['noofcontacts']) ? Cast::string($row['noofcontacts']).' subscribers' : null)),
            count($rows) === self::PAGE_SIZE ? Cast::string($start + self::PAGE_SIZE) : null,
        );
    }

    /**
     * @return array{token: string, base: string}
     *
     * @throws ConnectorFailed
     */
    private function login(NodeOptionsQuery $query): array
    {
        try {
            return resolve(CrmAccessTokens::class)->zohoApp($query->credentialData, 'campaigns');
        } catch (InvalidArgumentException|RuntimeException $exception) {
            throw new ConnectorFailed($exception->getMessage(), $exception->getCode(), $exception);
        }
    }
}
