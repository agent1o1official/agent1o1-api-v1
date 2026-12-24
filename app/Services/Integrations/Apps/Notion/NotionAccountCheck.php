<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Notion;

use App\Contracts\Integrations\ChecksAccount;
use App\Data\Integrations\AccountCheck;
use App\Models\Integrations\ConnectorCredential;
use Illuminate\Support\Facades\Http;

/** Check a Notion account by reading its own bot user. */
final class NotionAccountCheck implements ChecksAccount
{
    /**
     * Get the keys of the apps it checks.
     *
     * @return list<string>
     */
    public function connectors(): array
    {
        return ['notion'];
    }

    /** Check the account, naming it by its Notion workspace. */
    public function check(ConnectorCredential $credential, string $token): AccountCheck
    {
        $response = Http::withToken($token)->acceptJson()->timeout(10)->withHeaders(['Notion-Version' => '2022-06-28'])->get('https://api.notion.com/v1/users/me');

        return AccountCheck::fromResponse($response, $credential->connector->name, $response->json('bot.workspace_name') ?? $response->json('name'));
    }
}
