<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Jira;

use App\Contracts\Integrations\ChecksAccount;
use App\Data\Integrations\AccountCheck;
use App\Models\Integrations\ConnectorCredential;
use Illuminate\Support\Facades\Http;

/** Check an Atlassian account by listing the Jira sites it can open. */
final class JiraAccountCheck implements ChecksAccount
{
    /**
     * Get the keys of the apps it checks.
     *
     * @return list<string>
     */
    public function connectors(): array
    {
        return ['jira'];
    }

    /** Check the account, naming it by its sites; an account with no site fails. */
    public function check(ConnectorCredential $credential, string $token): AccountCheck
    {
        $response = Http::withToken($token)->acceptJson()->timeout(10)->get('https://api.atlassian.com/oauth/token/accessible-resources');
        $sites = [];

        foreach (is_array($response->json()) ? $response->json() : [] as $site) {
            $name = data_get($site, 'name');

            if (is_string($name) && $name !== '') {
                $sites[] = $name;
            }
        }

        if ($response->successful() && $sites === []) {
            return new AccountCheck(false, 'This Atlassian account has no Jira site. Connect one that can open a site.');
        }

        return AccountCheck::fromResponse($response, $credential->connector->name, implode(', ', $sites));
    }
}
