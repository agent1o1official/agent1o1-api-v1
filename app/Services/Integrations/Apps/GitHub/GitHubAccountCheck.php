<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\GitHub;

use App\Contracts\Integrations\ChecksAccount;
use App\Data\Integrations\AccountCheck;
use App\Models\Integrations\ConnectorCredential;
use Illuminate\Support\Facades\Http;

/** Check a GitHub account by reading the signed-in user. */
final class GitHubAccountCheck implements ChecksAccount
{
    /**
     * Get the keys of the apps it checks.
     *
     * @return list<string>
     */
    public function connectors(): array
    {
        return ['github'];
    }

    /** Check the account, naming it by login. */
    public function check(ConnectorCredential $credential, string $token): AccountCheck
    {
        $response = Http::withToken($token)->acceptJson()->timeout(10)->get('https://api.github.com/user');

        return AccountCheck::fromResponse($response, $credential->connector->name, $response->json('login'));
    }
}
