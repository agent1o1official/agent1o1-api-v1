<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Asana;

use App\Contracts\Integrations\ChecksAccount;
use App\Data\Integrations\AccountCheck;
use App\Models\Integrations\ConnectorCredential;
use Illuminate\Support\Facades\Http;

/** Check an Asana personal access token by reading its user. */
final class AsanaAccountCheck implements ChecksAccount
{
    /**
     * Get the keys of the apps it checks.
     *
     * @return list<string>
     */
    public function connectors(): array
    {
        return ['asana'];
    }

    /** Check the account, naming it by email. */
    public function check(ConnectorCredential $credential, string $token): AccountCheck
    {
        $response = Http::withToken($token)->acceptJson()->timeout(10)->get('https://app.asana.com/api/1.0/users/me');

        return AccountCheck::fromResponse($response, $credential->connector->name, $response->json('data.email') ?? $response->json('data.name'));
    }
}
