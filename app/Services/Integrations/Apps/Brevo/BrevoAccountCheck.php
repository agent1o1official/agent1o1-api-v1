<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Brevo;

use App\Contracts\Integrations\ChecksAccount;
use App\Data\Integrations\AccountCheck;
use App\Models\Integrations\ConnectorCredential;
use Illuminate\Support\Facades\Http;

/** Check a Brevo API key by reading its account. */
final class BrevoAccountCheck implements ChecksAccount
{
    /**
     * Get the keys of the apps it checks.
     *
     * @return list<string>
     */
    public function connectors(): array
    {
        return ['brevo'];
    }

    /** Check the key, naming the account by email. */
    public function check(ConnectorCredential $credential, string $token): AccountCheck
    {
        $response = Http::acceptJson()->timeout(10)->withHeaders(['api-key' => $token])->get('https://api.brevo.com/v3/account');

        return AccountCheck::fromResponse($response, $credential->connector->name, $response->json('email'));
    }
}
