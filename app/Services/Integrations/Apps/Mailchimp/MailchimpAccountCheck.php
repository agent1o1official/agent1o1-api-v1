<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Mailchimp;

use App\Contracts\Integrations\ChecksAccount;
use App\Data\Integrations\AccountCheck;
use App\Models\Integrations\ConnectorCredential;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/** Check a Mailchimp API key, which ends with its data centre. */
final class MailchimpAccountCheck implements ChecksAccount
{
    /**
     * Get the keys of the apps it checks.
     *
     * @return list<string>
     */
    public function connectors(): array
    {
        return ['mailchimp'];
    }

    /** Check the key, naming the account. */
    public function check(ConnectorCredential $credential, string $token): AccountCheck
    {
        $datacenter = Str::afterLast($token, '-');

        if (! str_contains($token, '-') || preg_match('/^[a-z]{2,4}\d{1,3}$/', $datacenter) !== 1) {
            return new AccountCheck(false, 'A Mailchimp API key ends with its data center, like -us21. Copy the whole key.');
        }

        $response = Http::acceptJson()->timeout(10)->withBasicAuth('flows', $token)->get("https://{$datacenter}.api.mailchimp.com/3.0/");

        return AccountCheck::fromResponse($response, $credential->connector->name, $response->json('account_name'));
    }
}
