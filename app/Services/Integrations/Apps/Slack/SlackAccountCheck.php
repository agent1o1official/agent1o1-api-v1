<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Slack;

use App\Contracts\Integrations\ChecksAccount;
use App\Data\Integrations\AccountCheck;
use App\Models\Integrations\ConnectorCredential;
use Illuminate\Support\Facades\Http;

/** Check a Slack account with auth.test, which answers 200 even when it refuses. */
final class SlackAccountCheck implements ChecksAccount
{
    /**
     * Get the keys of the apps it checks.
     *
     * @return list<string>
     */
    public function connectors(): array
    {
        return ['slack'];
    }

    /** Check the account, naming it "user @ team". */
    public function check(ConnectorCredential $credential, string $token): AccountCheck
    {
        $response = Http::withToken($token)->acceptJson()->timeout(10)->post('https://slack.com/api/auth.test');

        if ($response->successful() && $response->json('ok') !== true) {
            return AccountCheck::rejected($credential->connector->name);
        }

        $account = implode(' @ ', array_filter([$response->json('user'), $response->json('team')], is_string(...)));

        return AccountCheck::fromResponse($response, $credential->connector->name, $account);
    }
}
