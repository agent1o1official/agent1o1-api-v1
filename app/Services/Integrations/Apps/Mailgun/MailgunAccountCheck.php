<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Mailgun;

use App\Contracts\Integrations\ChecksAccount;
use App\Data\Integrations\AccountCheck;
use App\Models\Integrations\ConnectorCredential;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Support\Facades\Http;

/** Check a Mailgun key against its sending domain, in its region. */
final class MailgunAccountCheck implements ChecksAccount
{
    /**
     * Get the keys of the apps it checks.
     *
     * @return list<string>
     */
    public function connectors(): array
    {
        return ['mailgun'];
    }

    /** Check the key, naming the domain. */
    public function check(ConnectorCredential $credential, string $token): AccountCheck
    {
        $domain = strtolower(trim(Cast::string($credential->data['domain'] ?? '')));

        if (preg_match('/^[a-z0-9]([a-z0-9.-]*[a-z0-9])?$/', $domain) !== 1) {
            return new AccountCheck(false, 'Enter the sending domain, like mg.example.com.');
        }

        $host = strtolower(Cast::string($credential->data['region'] ?? '')) === 'eu' ? 'api.eu.mailgun.net' : 'api.mailgun.net';
        $response = Http::acceptJson()->timeout(10)->withBasicAuth('api', $token)->get("https://{$host}/v4/domains/{$domain}");

        return AccountCheck::fromResponse($response, $credential->connector->name, $response->json('domain.name'));
    }
}
