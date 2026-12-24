<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Trello;

use App\Contracts\Integrations\ChecksAccount;
use App\Data\Integrations\AccountCheck;
use App\Models\Integrations\ConnectorCredential;
use Illuminate\Support\Facades\Http;

/** Check a Trello API key and token by reading the member they belong to. */
final class TrelloAccountCheck implements ChecksAccount
{
    /**
     * Get the keys of the apps it checks.
     *
     * @return list<string>
     */
    public function connectors(): array
    {
        return ['trello'];
    }

    /** Check the account, naming it by username; the API key is needed as well as the token. */
    public function check(ConnectorCredential $credential, string $token): AccountCheck
    {
        $appKey = $credential->data['app_key'] ?? null;

        if (! is_string($appKey) || trim($appKey) === '') {
            return new AccountCheck(false, "{$credential->connector->name} needs the API key as well as the token.");
        }

        $response = Http::acceptJson()->timeout(10)->get('https://api.trello.com/1/members/me', ['key' => trim($appKey), 'token' => $token, 'fields' => 'fullName,username']);

        return AccountCheck::fromResponse($response, $credential->connector->name, $response->json('username') ?? $response->json('fullName'));
    }
}
