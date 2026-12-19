<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Postmark;

use App\Contracts\Integrations\ChecksAccount;
use App\Data\Integrations\AccountCheck;
use App\Models\Integrations\ConnectorCredential;
use Illuminate\Support\Facades\Http;

/** Check a Postmark server token by reading its server. */
final class PostmarkAccountCheck implements ChecksAccount
{
    /**
     * Get the keys of the apps it checks.
     *
     * @return list<string>
     */
    public function connectors(): array
    {
        return ['postmark'];
    }

    /** Check the token, naming the server. */
    public function check(ConnectorCredential $credential, string $token): AccountCheck
    {
        $response = Http::acceptJson()->timeout(10)->withHeaders(['X-Postmark-Server-Token' => $token])->get('https://api.postmarkapp.com/server');

        return AccountCheck::fromResponse($response, $credential->connector->name, $response->json('Name'));
    }
}
