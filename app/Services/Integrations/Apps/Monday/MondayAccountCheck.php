<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Monday;

use App\Contracts\Integrations\ChecksAccount;
use App\Data\Integrations\AccountCheck;
use App\Models\Integrations\ConnectorCredential;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Support\Facades\Http;

/** Check a monday.com token, which answers 200 with an errors list when refused. */
final class MondayAccountCheck implements ChecksAccount
{
    /**
     * Get the keys of the apps it checks.
     *
     * @return list<string>
     */
    public function connectors(): array
    {
        return ['monday'];
    }

    /** Check the token, naming the user by email. */
    public function check(ConnectorCredential $credential, string $token): AccountCheck
    {
        $response = Http::acceptJson()->timeout(10)->withHeaders(['Authorization' => $token, 'API-Version' => '2024-10'])->post('https://api.monday.com/v2', ['query' => '{ me { name email } }']);

        if ($response->successful() && $response->json('errors') !== null) {
            return new AccountCheck(false, Cast::string($response->json('errors.0.message')) ?: 'monday.com refused the token.');
        }

        return AccountCheck::fromResponse($response, $credential->connector->name, $response->json('data.me.email'));
    }
}
