<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Zoho;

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
 * The modules you can create records in, and the active users. Zoho's login is a
 * client id, secret and refresh token traded for a short-lived access token (kept
 * for the hour) that is used at the data center's own address. It can't search, so a
 * search filters what came back.
 */
class ZohoOptions extends HttpOptionsSource
{
    public function sources(): array
    {
        return ['zoho.modules', 'zoho.users'];
    }

    protected function appName(): string
    {
        return 'Zoho CRM';
    }

    protected function http(NodeOptionsQuery $query): PendingRequest
    {
        return Http::withHeaders(['Authorization' => 'Zoho-oauthtoken '.$this->login($query)['token']])->acceptJson()->timeout(self::TIMEOUT_SECONDS);
    }

    public function load(string $source, NodeOptionsQuery $query): NodeOptionsPage
    {
        $base = $this->login($query)['api'].'/crm/v7';

        if ($source === 'zoho.users') {
            $users = collect(Cast::rows($this->getJson($query, $base.'/users', ['type' => 'ActiveUsers'])['users'] ?? []))
                ->filter(fn (array $user): bool => isset($user['id']) && $query->matches(Cast::string($user['full_name'] ?? ''), Cast::string($user['email'] ?? '')));

            return new NodeOptionsPage($users->map(fn (array $user): NodeOption => new NodeOption(Cast::string($user['id']), Cast::string($user['full_name'] ?? $user['id']), $user['email'] ?? null)));
        }

        $modules = collect(Cast::rows($this->getJson($query, $base.'/settings/modules')['modules'] ?? []))
            ->filter(fn (array $module): bool => isset($module['api_name']) && ($module['api_supported'] ?? false) && ($module['creatable'] ?? false) && $query->matches(Cast::string($module['api_name']), Cast::string($module['plural_label'] ?? '')));

        return new NodeOptionsPage($modules->map(fn (array $module): NodeOption => new NodeOption(Cast::string($module['api_name']), Cast::string($module['plural_label'] ?? $module['api_name']), ($module['generated_type'] ?? 'default') === 'custom' ? 'Custom' : null)));
    }

    /**
     * @return array{token: string, api: string}
     *
     * @throws ConnectorFailed
     */
    private function login(NodeOptionsQuery $query): array
    {
        try {
            return resolve(CrmAccessTokens::class)->zoho($query->credentialData);
        } catch (InvalidArgumentException|RuntimeException $exception) {
            throw new ConnectorFailed($exception->getMessage(), $exception->getCode(), $exception);
        }
    }
}
