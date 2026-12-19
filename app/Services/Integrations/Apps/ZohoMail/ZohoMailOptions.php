<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ZohoMail;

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
 * The folders of a Zoho Mail account (the connection's account id, else the first
 * account the login sees). Mail can't search them, so a search filters what came back.
 */
class ZohoMailOptions extends HttpOptionsSource
{
    public function sources(): array
    {
        return ['zoho_mail.folders'];
    }

    protected function appName(): string
    {
        return 'Zoho Mail';
    }

    protected function http(NodeOptionsQuery $query): PendingRequest
    {
        return Http::withHeaders(['Authorization' => 'Zoho-oauthtoken '.$this->login($query)['token']])->acceptJson()->timeout(self::TIMEOUT_SECONDS);
    }

    public function load(string $source, NodeOptionsQuery $query): NodeOptionsPage
    {
        $base = $this->login($query)['base'];
        $account = trim(Cast::string($query->credentialData['account_id'] ?? ''));

        if (preg_match('/^\d+$/', $account) !== 1) {
            $account = Cast::string(data_get($this->getJson($query, $base.'/accounts'), 'data.0.accountId'));
        }

        if ($account === '') {
            throw new ConnectorFailed('Zoho Mail did not show an account for this login.');
        }

        $folders = collect(Cast::rows($this->getJson($query, $base."/accounts/{$account}/folders")['data'] ?? []))
            ->filter(fn (array $folder): bool => isset($folder['folderId']) && $query->matches(Cast::string($folder['folderName'] ?? '')));

        return new NodeOptionsPage($folders->map(fn (array $folder): NodeOption => new NodeOption(Cast::string($folder['folderId']), Cast::string($folder['folderName'] ?? $folder['folderId']))));
    }

    /**
     * @return array{token: string, base: string}
     *
     * @throws ConnectorFailed
     */
    private function login(NodeOptionsQuery $query): array
    {
        try {
            return resolve(CrmAccessTokens::class)->zohoApp($query->credentialData, 'mail');
        } catch (InvalidArgumentException|RuntimeException $exception) {
            throw new ConnectorFailed($exception->getMessage(), $exception->getCode(), $exception);
        }
    }
}
