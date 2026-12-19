<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Kit;

use App\Contracts\Integrations\ChecksAccount;
use App\Data\Integrations\AccountCheck;
use App\Models\Integrations\ConnectorCredential;
use Illuminate\Support\Facades\Http;

/** Check a Kit API key by reading its account. */
final class KitAccountCheck implements ChecksAccount
{
    /**
     * Get the keys of the apps it checks.
     *
     * @return list<string>
     */
    public function connectors(): array
    {
        return ['kit'];
    }

    /** Check the key, naming the account. */
    public function check(ConnectorCredential $credential, string $token): AccountCheck
    {
        $response = Http::acceptJson()->timeout(10)->withHeaders(['X-Kit-Api-Key' => $token])->get('https://api.kit.com/v4/account');

        return AccountCheck::fromResponse($response, $credential->connector->name, $response->json('account.name') ?? $response->json('user.email'));
    }
}
