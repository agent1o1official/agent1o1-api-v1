<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Twilio;

use App\Contracts\Integrations\ChecksAccount;
use App\Data\Integrations\AccountCheck;
use App\Models\Integrations\ConnectorCredential;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Support\Facades\Http;

/** Check a Twilio account SID and auth token by reading the account. */
final class TwilioAccountCheck implements ChecksAccount
{
    /**
     * Get the keys of the apps it checks.
     *
     * @return list<string>
     */
    public function connectors(): array
    {
        return ['twilio'];
    }

    /** Check the login, naming the account. */
    public function check(ConnectorCredential $credential, string $token): AccountCheck
    {
        $sid = trim(Cast::string($credential->data['account_sid'] ?? ''));

        if ($sid === '') {
            return new AccountCheck(false, 'Twilio needs both the account SID and the auth token.');
        }

        $response = Http::acceptJson()->timeout(10)->withBasicAuth($sid, $token)->get("https://api.twilio.com/2010-04-01/Accounts/{$sid}.json");

        return AccountCheck::fromResponse($response, $credential->connector->name, $response->json('friendly_name'));
    }
}
