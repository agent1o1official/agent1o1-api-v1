<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\HubSpot;

use App\Contracts\Integrations\ChecksAccount;
use App\Data\Integrations\AccountCheck;
use App\Models\Integrations\ConnectorCredential;
use Illuminate\Support\Facades\Http;

/** Check a HubSpot private app token by reading the account's details. */
final class HubSpotAccountCheck implements ChecksAccount
{
    /**
     * Get the keys of the apps it checks.
     *
     * @return list<string>
     */
    public function connectors(): array
    {
        return ['hubspot'];
    }

    /** Check the account, naming it by portal. */
    public function check(ConnectorCredential $credential, string $token): AccountCheck
    {
        $response = Http::withToken($token)->acceptJson()->timeout(10)->get('https://api.hubapi.com/account-info/v3/details');
        $portal = $response->json('portalId');

        return AccountCheck::fromResponse($response, $credential->connector->name, is_scalar($portal) ? 'Portal '.$portal : null);
    }
}
