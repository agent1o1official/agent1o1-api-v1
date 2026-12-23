<?php

declare(strict_types=1);

namespace App\Actions\Channels;

use App\Actions\Workspaces\RecordAuditEvent;
use App\Data\Channels\ConnectedAccount;
use App\Enums\Channels\ChannelKind;
use App\Enums\Workspaces\AuditAction;
use App\Exceptions\Channels\ChannelConnectFailed;
use App\Models\Channels\ChannelAccount;
use App\Services\Channels\ChannelManager;
use App\Services\Channels\Drivers\TelegramDriver;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Support\Str;
use Throwable;

/**
 * Replace the keys of a connected bot, number or app, keeping its address, conversations and what answers it.
 *
 * The service checks the new keys before they are saved, and they must be for
 * the account that is connected; another one is connected on its own.
 */
final readonly class ReplaceChannelCredentials
{
    public function __construct(
        private ChannelManager $channels,
        private RecordAuditEvent $audit,
    ) {}

    /**
     * Replace them; those not given stay as they are.
     *
     * @param  array<string, mixed>  $credentials
     *
     * @throws ChannelConnectFailed
     */
    public function handle(ChannelAccount $account, array $credentials): ChannelAccount
    {
        if (! $account->hasOwnKeys()) {
            throw new ChannelConnectFailed("This {$account->kind->label()} account has no keys to replace.");
        }

        $account->credentials = [...$account->credentials ?? [], ...$credentials];
        $this->assertSameAccount($account, $this->namedByKeys($account));
        $this->assertSameAccount($account, $this->check($account));

        $account->save();
        $this->audit->handle($account->workspace, AuditAction::ChannelAccountUpdated, $account, ['changed' => ['credentials']]);

        return $account;
    }

    /** Check the new keys with the service, getting the account they are for. */
    private function check(ChannelAccount $account): string
    {
        $driver = $this->channels->for($account->kind);
        $url = $this->channels->webhookUrl($account);

        if (! $driver instanceof TelegramDriver) {
            $connected = $driver->connect($account, $url);
            $this->assertAppIsFree($account, $connected);
            $account->app_key = $connected->appKey;

            return $connected->externalId;
        }

        // Telegram's repoint keeps the updates waiting for the bot, which connecting would drop.
        try {
            $driver->repoint($account, $url);
        } catch (Throwable) {
            throw new ChannelConnectFailed('Telegram refused the bot token. Copy it again from BotFather.');
        }

        return $this->namedByKeys($account);
    }

    /** Get the account the keys themselves name, known before the service is asked, as asking would move another bot's or number's webhook here. */
    private function namedByKeys(ChannelAccount $account): string
    {
        return match ($account->kind) {
            ChannelKind::Telegram => Str::before($account->credential('token') ?? '', ':'),
            ChannelKind::WhatsApp => $account->credential('phone_number_id') ?? '',
            ChannelKind::Sms => $account->credential('phone_number') ?? '',
            default => Cast::string($account->external_id),
        };
    }

    /**
     * Refuse the keys of an app that is already connected as another account.
     *
     * @throws ChannelConnectFailed
     */
    private function assertAppIsFree(ChannelAccount $account, ConnectedAccount $connected): void
    {
        $isTaken = ChannelAccount::query()
            ->where('kind', $account->kind)
            ->where('external_id', $connected->externalId)
            ->where('app_key', $connected->appKey)
            ->whereKeyNot($account->id)
            ->exists();

        if ($isTaken) {
            throw new ChannelConnectFailed("Those keys are for another {$account->kind->label()} account that is already connected.");
        }
    }

    /**
     * Refuse keys that are for another account.
     *
     * @throws ChannelConnectFailed
     */
    private function assertSameAccount(ChannelAccount $account, string $externalId): void
    {
        if ($externalId !== $account->external_id) {
            throw new ChannelConnectFailed("Those keys are for another {$account->kind->label()} account. Connect it as a new one instead.");
        }
    }
}
