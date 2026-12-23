<?php

declare(strict_types=1);

namespace App\Actions\Channels;

use App\Actions\Workspaces\RecordAuditEvent;
use App\Contracts\Channels\ChannelDriver;
use App\Contracts\Channels\ChecksReplacedKeys;
use App\Contracts\Channels\NamesAccountInKeys;
use App\Data\Channels\ConnectedAccount;
use App\Enums\Workspaces\AuditAction;
use App\Exceptions\Channels\ChannelConnectFailed;
use App\Models\Channels\ChannelAccount;
use App\Services\Channels\ChannelManager;

/**
 * Replace the keys of a connected bot, number or app, keeping its address, conversations and what answers it.
 *
 * The service checks the new keys before they are saved, and they must be for
 * the account that is connected; another one is connected on its own.
 */
final readonly class ReplaceChannelCredentials
{
    /** Create a new action instance. */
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
        $driver = $this->channels->for($account->kind);

        if ($driver instanceof NamesAccountInKeys) {
            $this->assertSameAccount($account, $driver->accountNamedInKeys($account));
        }

        $this->assertSameAccount($account, $this->check($driver, $account));

        $account->save();
        $this->audit->handle($account->workspace, AuditAction::ChannelAccountUpdated, $account, ['changed' => ['credentials']]);

        return $account;
    }

    /**
     * Check the new keys with the service, getting the account they are for.
     *
     * @throws ChannelConnectFailed
     */
    private function check(ChannelDriver $driver, ChannelAccount $account): string
    {
        $url = $this->channels->webhookUrl($account);
        $connected = $driver instanceof ChecksReplacedKeys ? $driver->checkReplacedKeys($account, $url) : $driver->connect($account, $url);

        $this->assertAppIsFree($account, $connected);
        $account->app_key = $connected->appKey;

        return $connected->externalId;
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
