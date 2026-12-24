<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Telegram;

use App\Contracts\Integrations\ChecksAccount;
use App\Data\Integrations\AccountCheck;
use App\Models\Integrations\ConnectorCredential;
use Illuminate\Support\Facades\Http;

/** Check a Telegram bot token with getMe, which can answer 200 with ok false. */
final class TelegramAccountCheck implements ChecksAccount
{
    /**
     * Get the keys of the apps it checks.
     *
     * @return list<string>
     */
    public function connectors(): array
    {
        return ['telegram'];
    }

    /** Check the bot, naming it by @username. */
    public function check(ConnectorCredential $credential, string $token): AccountCheck
    {
        $response = Http::acceptJson()->timeout(10)->get('https://api.telegram.org/bot'.$token.'/getMe');

        if (in_array($response->status(), [401, 404], true) || ($response->successful() && $response->json('ok') !== true)) {
            return AccountCheck::rejected($credential->connector->name);
        }

        $username = $response->json('result.username');

        return AccountCheck::fromResponse($response, $credential->connector->name, is_string($username) ? '@'.$username : null);
    }
}
