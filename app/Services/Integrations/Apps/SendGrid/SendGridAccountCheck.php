<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\SendGrid;

use App\Contracts\Integrations\ChecksAccount;
use App\Data\Integrations\AccountCheck;
use App\Models\Integrations\ConnectorCredential;
use Illuminate\Support\Facades\Http;

/** Check a SendGrid key; one without the account scope still works for sending. */
final class SendGridAccountCheck implements ChecksAccount
{
    /**
     * Get the keys of the apps it checks.
     *
     * @return list<string>
     */
    public function connectors(): array
    {
        return ['sendgrid'];
    }

    /** Check the key; only a refusal of the key itself fails. */
    public function check(ConnectorCredential $credential, string $token): AccountCheck
    {
        $response = Http::acceptJson()->timeout(10)->withToken($token)->get('https://api.sendgrid.com/v3/user/account');

        return $response->status() === 403
            ? new AccountCheck(true, "Connected to {$credential->connector->name} (the key can't read the account name).")
            : AccountCheck::fromResponse($response, $credential->connector->name, $response->json('type'));
    }
}
