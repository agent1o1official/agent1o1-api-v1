<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Discord;

use App\Contracts\Integrations\ChecksAccount;
use App\Data\Integrations\AccountCheck;
use App\Models\Integrations\ConnectorCredential;
use Illuminate\Support\Facades\Http;

/** Check a Discord bot token by reading the bot's own user. */
final class DiscordAccountCheck implements ChecksAccount
{
    /**
     * Get the keys of the apps it checks.
     *
     * @return list<string>
     */
    public function connectors(): array
    {
        return ['discord'];
    }

    /** Check the bot, naming it by username. */
    public function check(ConnectorCredential $credential, string $token): AccountCheck
    {
        $response = Http::withHeaders(['Authorization' => 'Bot '.$token])->acceptJson()->timeout(10)->get('https://discord.com/api/v10/users/@me');

        return AccountCheck::fromResponse($response, $credential->connector->name, $response->json('username'));
    }
}
