<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Gmail;

use App\Contracts\Integrations\ChecksAccount;
use App\Data\Integrations\AccountCheck;
use App\Models\Integrations\ConnectorCredential;
use Illuminate\Support\Facades\Http;

/** Check a Google account, for Gmail and every Google app, with Google's token info. */
final class GoogleAccountCheck implements ChecksAccount
{
    /**
     * Get the keys of the apps it checks.
     *
     * @return list<string>
     */
    public function connectors(): array
    {
        return ['gmail', 'google_drive', 'google_sheets', 'google_calendar', 'google_docs', 'google_slides', 'google_forms', 'google_tasks', 'google_contacts', 'google_analytics', 'google_search_console', 'google_youtube'];
    }

    /** Check the account, naming it by email. */
    public function check(ConnectorCredential $credential, string $token): AccountCheck
    {
        $response = Http::acceptJson()->timeout(10)->get('https://www.googleapis.com/oauth2/v3/tokeninfo', ['access_token' => $token]);

        if ($response->status() === 400) {
            return AccountCheck::rejected($credential->connector->name);
        }

        return AccountCheck::fromResponse($response, $credential->connector->name, $response->json('email'));
    }
}
