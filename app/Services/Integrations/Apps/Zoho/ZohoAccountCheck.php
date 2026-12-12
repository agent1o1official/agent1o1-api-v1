<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Zoho;

use App\Contracts\Integrations\ChecksAccount;
use App\Data\Integrations\AccountCheck;
use App\Models\Integrations\ConnectorCredential;
use App\Services\Integrations\Credentials\CrmAccessTokens;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use RuntimeException;

/** Check a Zoho CRM login by reading the signed-in user. */
final readonly class ZohoAccountCheck implements ChecksAccount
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
        return ['zoho'];
    }

    /** Log in, naming the user by email. */
    public function check(ConnectorCredential $credential, string $token): AccountCheck
    {
        try {
            $login = $this->tokens->zoho($credential->data);
        } catch (InvalidArgumentException|RuntimeException $exception) {
            return new AccountCheck(false, $exception->getMessage());
        }

        $response = Http::acceptJson()->timeout(10)->withHeaders(['Authorization' => 'Zoho-oauthtoken '.$login['token']])->get($login['api'].'/crm/v7/users', ['type' => 'CurrentUser']);

        return AccountCheck::fromResponse($response, $credential->connector->name, $response->json('users.0.email'));
    }
}
