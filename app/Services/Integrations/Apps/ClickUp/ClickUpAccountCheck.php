<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ClickUp;

use App\Contracts\Integrations\ChecksAccount;
use App\Data\Integrations\AccountCheck;
use App\Models\Integrations\ConnectorCredential;
use Illuminate\Support\Facades\Http;

/** Check a ClickUp personal token by reading its user. */
final class ClickUpAccountCheck implements ChecksAccount
{
    /**
     * Get the keys of the apps it checks.
     *
     * @return list<string>
     */
    public function connectors(): array
    {
        return ['clickup'];
    }

    /** Check the account, naming it by email. */
    public function check(ConnectorCredential $credential, string $token): AccountCheck
    {
        $response = Http::withHeaders(['Authorization' => $token])->acceptJson()->timeout(10)->get('https://api.clickup.com/api/v2/user');

        return AccountCheck::fromResponse($response, $credential->connector->name, $response->json('user.email') ?? $response->json('user.username'));
    }
}
