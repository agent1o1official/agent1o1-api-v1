<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ZohoDesk;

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
 * The departments and the active agents of a Zoho Desk organization. Desk can't
 * search them, so a search filters what came back.
 */
class ZohoDeskOptions extends HttpOptionsSource
{
    public function sources(): array
    {
        return ['zoho_desk.departments', 'zoho_desk.agents'];
    }

    protected function appName(): string
    {
        return 'Zoho Desk';
    }

    protected function http(NodeOptionsQuery $query): PendingRequest
    {
        $org = trim(Cast::string($query->credentialData['org_id'] ?? ''));

        if (preg_match('/^\d+$/', $org) !== 1) {
            throw new ConnectorFailed('Add the Zoho Desk organization id to the connection.');
        }

        return Http::withHeaders(['Authorization' => 'Zoho-oauthtoken '.$this->login($query)['token'], 'orgId' => $org])->acceptJson()->timeout(self::TIMEOUT_SECONDS);
    }

    public function load(string $source, NodeOptionsQuery $query): NodeOptionsPage
    {
        $base = $this->login($query)['base'];

        if ($source === 'zoho_desk.agents') {
            $agents = collect(Cast::rows($this->getJson($query, $base.'/agents', ['status' => 'ACTIVE', 'limit' => 100])['data'] ?? []))
                ->filter(fn (array $agent): bool => isset($agent['id']) && $query->matches(trim(Cast::string($agent['firstName'] ?? '').' '.Cast::string($agent['lastName'] ?? '')), Cast::string($agent['emailId'] ?? '')));

            return new NodeOptionsPage($agents->map(fn (array $agent): NodeOption => new NodeOption(Cast::string($agent['id']), trim(Cast::string($agent['firstName'] ?? '').' '.Cast::string($agent['lastName'] ?? '')) ?: Cast::string($agent['name'] ?? $agent['id']), $agent['emailId'] ?? null)));
        }

        $departments = collect(Cast::rows($this->getJson($query, $base.'/departments', ['limit' => 100])['data'] ?? []))
            ->filter(fn (array $department): bool => isset($department['id']) && $query->matches(Cast::string($department['name'] ?? '')));

        return new NodeOptionsPage($departments->map(fn (array $department): NodeOption => new NodeOption(Cast::string($department['id']), Cast::string($department['name'] ?? $department['id']))));
    }

    /**
     * @return array{token: string, base: string}
     *
     * @throws ConnectorFailed
     */
    private function login(NodeOptionsQuery $query): array
    {
        try {
            return resolve(CrmAccessTokens::class)->zohoApp($query->credentialData, 'desk');
        } catch (InvalidArgumentException|RuntimeException $exception) {
            throw new ConnectorFailed($exception->getMessage(), $exception->getCode(), $exception);
        }
    }
}
