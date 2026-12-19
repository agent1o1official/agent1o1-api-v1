<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Linear;

use App\Contracts\Integrations\ChecksAccount;
use App\Data\Integrations\AccountCheck;
use App\Models\Integrations\ConnectorCredential;
use Illuminate\Support\Facades\Http;

/** Check a Linear account by asking GraphQL who is signed in; a refused token answers 200 with errors. */
final class LinearAccountCheck implements ChecksAccount
{
    /**
     * Get the keys of the apps it checks.
     *
     * @return list<string>
     */
    public function connectors(): array
    {
        return ['linear'];
    }

    /** Check the account, naming it by email. */
    public function check(ConnectorCredential $credential, string $token): AccountCheck
    {
        $response = Http::withToken($token)->acceptJson()->timeout(10)->post('https://api.linear.app/graphql', ['query' => '{ viewer { name email } }']);

        if ($response->successful() && ! empty($response->json('errors'))) {
            return AccountCheck::rejected($credential->connector->name);
        }

        return AccountCheck::fromResponse($response, $credential->connector->name, $response->json('data.viewer.email') ?? $response->json('data.viewer.name'));
    }
}
