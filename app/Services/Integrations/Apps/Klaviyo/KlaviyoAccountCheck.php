<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Klaviyo;

use App\Contracts\Integrations\ChecksAccount;
use App\Data\Integrations\AccountCheck;
use App\Models\Integrations\ConnectorCredential;
use Illuminate\Support\Facades\Http;

/** Check a Klaviyo private key by reading its account. */
final class KlaviyoAccountCheck implements ChecksAccount
{
    /**
     * Get the keys of the apps it checks.
     *
     * @return list<string>
     */
    public function connectors(): array
    {
        return ['klaviyo'];
    }

    /** Check the key, naming the organisation. */
    public function check(ConnectorCredential $credential, string $token): AccountCheck
    {
        $response = Http::acceptJson()->timeout(10)->withHeaders(['Authorization' => 'Klaviyo-API-Key '.$token, 'revision' => '2024-10-15'])->get('https://a.klaviyo.com/api/accounts/');

        return AccountCheck::fromResponse($response, $credential->connector->name, $response->json('data.0.attributes.contact_information.organization_name'));
    }
}
