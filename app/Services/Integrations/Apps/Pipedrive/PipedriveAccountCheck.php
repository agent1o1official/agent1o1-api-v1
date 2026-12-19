<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Pipedrive;

use App\Contracts\Integrations\ChecksAccount;
use App\Data\Integrations\AccountCheck;
use App\Models\Integrations\ConnectorCredential;
use Illuminate\Support\Facades\Http;

/** Check a Pipedrive API token by reading its user. */
final class PipedriveAccountCheck implements ChecksAccount
{
    /**
     * Get the keys of the apps it checks.
     *
     * @return list<string>
     */
    public function connectors(): array
    {
        return ['pipedrive'];
    }

    /** Check the token, naming the user by email. */
    public function check(ConnectorCredential $credential, string $token): AccountCheck
    {
        $response = Http::acceptJson()->timeout(10)->withHeaders(['x-api-token' => $token])->get('https://api.pipedrive.com/v1/users/me');

        return AccountCheck::fromResponse($response, $credential->connector->name, $response->json('data.email') ?? $response->json('data.name'));
    }
}
