<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Outlook;

use App\Contracts\Integrations\ChecksAccount;
use App\Data\Integrations\AccountCheck;
use App\Models\Integrations\ConnectorCredential;
use Illuminate\Support\Facades\Http;

/** Check a Microsoft account, for Outlook and Teams, by reading the signed-in user from Microsoft Graph. */
final class MicrosoftAccountCheck implements ChecksAccount
{
    /**
     * Get the keys of the apps it checks.
     *
     * @return list<string>
     */
    public function connectors(): array
    {
        return ['outlook', 'microsoft_teams'];
    }

    /** Check the account, naming it by email. */
    public function check(ConnectorCredential $credential, string $token): AccountCheck
    {
        $response = Http::withToken($token)->acceptJson()->timeout(10)->get('https://graph.microsoft.com/v1.0/me');

        return AccountCheck::fromResponse($response, $credential->connector->name, $response->json('mail') ?? $response->json('userPrincipalName'));
    }
}
