<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Salesforce;

use App\Contracts\Integrations\ChecksAccount;
use App\Data\Integrations\AccountCheck;
use App\Models\Integrations\ConnectorCredential;
use App\Services\Integrations\Credentials\CrmAccessTokens;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use RuntimeException;

/** Check a Salesforce client id and secret by logging in and reading the org's limits. */
final readonly class SalesforceAccountCheck implements ChecksAccount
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
        return ['salesforce'];
    }

    /** Log in, naming the account by its instance. */
    public function check(ConnectorCredential $credential, string $token): AccountCheck
    {
        try {
            $login = $this->tokens->salesforce($credential->data);
        } catch (InvalidArgumentException|RuntimeException $exception) {
            return new AccountCheck(false, $exception->getMessage());
        }

        $response = Http::acceptJson()->timeout(10)->withToken($login['token'])->get($login['instance'].'/services/data/v62.0/limits');

        return AccountCheck::fromResponse($response, $credential->connector->name, parse_url($login['instance'], PHP_URL_HOST));
    }
}
