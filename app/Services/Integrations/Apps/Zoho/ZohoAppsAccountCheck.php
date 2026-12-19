<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Zoho;

use App\Contracts\Integrations\ChecksAccount;
use App\Data\Integrations\AccountCheck;
use App\Models\Integrations\ConnectorCredential;
use App\Services\Integrations\Credentials\CrmAccessTokens;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use RuntimeException;

/** Check a login to one of the other Zoho apps by reading something every account has in that app. */
final readonly class ZohoAppsAccountCheck implements ChecksAccount
{
    public function __construct(
        private CrmAccessTokens $tokens,
    ) {}

    /**
     * Get the keys of the apps it checks.
     *
     * @return list<string>
     */
    public function connectors(): array
    {
        return ['zoho_desk', 'zoho_books', 'zoho_projects', 'zoho_campaigns', 'zoho_mail', 'zoho_cliq'];
    }

    /** Log in and make one cheap read in the app. */
    public function check(ConnectorCredential $credential, string $token): AccountCheck
    {
        $app = substr($credential->connector->key, 5);

        try {
            $login = $this->tokens->zohoApp($credential->data, $app);
        } catch (InvalidArgumentException|RuntimeException $exception) {
            return new AccountCheck(false, $exception->getMessage());
        }

        [$path, $headers, $query] = match ($app) {
            'desk' => ['/organizations', ['orgId' => trim(Cast::string($credential->data['org_id'] ?? ''))], []],
            'books' => ['/organizations', [], []],
            'projects' => ['/portals', [], []],
            'campaigns' => ['/getmailinglists', [], ['resfmt' => 'JSON', 'range' => 1, 'fromindex' => 1]],
            'mail' => ['/accounts', [], []],
            default => ['/users', [], ['limit' => 1]],
        };

        $response = Http::acceptJson()->timeout(10)->withHeaders(['Authorization' => 'Zoho-oauthtoken '.$login['token'], ...$headers])->get($login['base'].$path, $query);

        return AccountCheck::fromResponse($response, $credential->connector->name);
    }
}
