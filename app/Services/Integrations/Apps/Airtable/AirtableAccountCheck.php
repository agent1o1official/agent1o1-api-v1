<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Airtable;

use App\Contracts\Integrations\ChecksAccount;
use App\Data\Integrations\AccountCheck;
use App\Models\Integrations\ConnectorCredential;
use Illuminate\Support\Facades\Http;

/** Check an Airtable personal access token with whoami. */
final class AirtableAccountCheck implements ChecksAccount
{
    /**
     * Get the keys of the apps it checks.
     *
     * @return list<string>
     */
    public function connectors(): array
    {
        return ['airtable'];
    }

    /** Check the account, naming it by email. */
    public function check(ConnectorCredential $credential, string $token): AccountCheck
    {
        $response = Http::withToken($token)->acceptJson()->timeout(10)->get('https://api.airtable.com/v0/meta/whoami');

        return AccountCheck::fromResponse($response, $credential->connector->name, $response->json('email') ?? $response->json('id'));
    }
}
