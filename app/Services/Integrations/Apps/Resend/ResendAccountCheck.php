<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Resend;

use App\Contracts\Integrations\ChecksAccount;
use App\Data\Integrations\AccountCheck;
use App\Models\Integrations\ConnectorCredential;
use Illuminate\Support\Facades\Http;

/** Check a Resend key; a sending-only key is refused domains but is still real. */
final class ResendAccountCheck implements ChecksAccount
{
    /**
     * Get the keys of the apps it checks.
     *
     * @return list<string>
     */
    public function connectors(): array
    {
        return ['resend'];
    }

    /** Check the key. */
    public function check(ConnectorCredential $credential, string $token): AccountCheck
    {
        $response = Http::acceptJson()->timeout(10)->withToken($token)->get('https://api.resend.com/domains');

        return $response->status() === 401 && $response->json('name') === 'restricted_api_key'
            ? new AccountCheck(true, "Connected to {$credential->connector->name} (a sending-only key).")
            : AccountCheck::fromResponse($response, $credential->connector->name);
    }
}
