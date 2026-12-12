<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Typeform;

use App\Contracts\Integrations\ChecksAccount;
use App\Data\Integrations\AccountCheck;
use App\Models\Integrations\ConnectorCredential;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Support\Facades\Http;

/** Check a Typeform token in its region by reading its account. */
final class TypeformAccountCheck implements ChecksAccount
{
    /**
     * Get the keys of the apps it checks.
     *
     * @return list<string>
     */
    public function connectors(): array
    {
        return ['typeform'];
    }

    /** Check the token, naming the account by email. */
    public function check(ConnectorCredential $credential, string $token): AccountCheck
    {
        $host = strtolower(Cast::string($credential->data['region'] ?? '')) === 'eu' ? 'api.eu.typeform.com' : 'api.typeform.com';
        $response = Http::acceptJson()->timeout(10)->withToken($token)->get("https://{$host}/me");

        return AccountCheck::fromResponse($response, $credential->connector->name, $response->json('email') ?? $response->json('alias'));
    }
}
