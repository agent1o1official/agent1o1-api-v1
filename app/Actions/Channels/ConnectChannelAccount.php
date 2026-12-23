<?php

declare(strict_types=1);

namespace App\Actions\Channels;

use App\Actions\Workspaces\RecordAuditEvent;
use App\Contracts\Channels\ChannelDriver;
use App\Data\Channels\ConnectedAccount;
use App\Enums\Channels\ChannelKind;
use App\Enums\Workspaces\AuditAction;
use App\Exceptions\Channels\ChannelConnectFailed;
use App\Exceptions\Channels\ChannelUnavailable;
use App\Models\Auth\User;
use App\Models\Channels\ChannelAccount;
use App\Models\Workspaces\Workspace;
use App\Services\Channels\ChannelAvailability;
use App\Services\Channels\ChannelManager;
use App\Services\Channels\Drivers\TelegramDriver;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Connect a bot, number or app: the driver checks the credentials and points the service's webhook at the account's own URL.
 *
 * An account already connected elsewhere is refused, so two workspaces can't
 * both receive one bot's messages.
 */
final readonly class ConnectChannelAccount
{
    public function __construct(
        private ChannelAvailability $availability,
        private ChannelManager $channels,
        private RecordAuditEvent $audit,
    ) {}

    /**
     * Connect it.
     *
     * @param  array<string, mixed>  $credentials
     *
     * @throws ChannelUnavailable
     * @throws ChannelConnectFailed
     */
    public function handle(Workspace $workspace, User $user, ChannelKind $kind, string $name, array $credentials, ?string $destination = null, ?string $destinationId = null): ChannelAccount
    {
        $this->availability->assertCanConnect($kind, $workspace);
        $driver = $this->channels->for($kind);

        $account = new ChannelAccount([
            'workspace_id' => $workspace->id,
            'kind' => $kind,
            'name' => $name,
            'credentials' => $credentials,
            'webhook_secret' => Str::random(64),
            'destination' => $destination,
            'destination_id' => $destinationId,
            'created_by' => $user->id,
        ]);
        $account->id = (string) Str::uuid7();

        $connected = $driver->connect($account, route('hooks.channels', ['account' => $account->id, 'secret' => $account->webhook_secret]));

        $this->assertNotConnected($driver, $kind, $connected);

        try {
            return DB::transaction(function () use ($account, $connected, $workspace): ChannelAccount {
                $account->forceFill(['external_id' => $connected->externalId, 'app_key' => $connected->appKey, 'name' => $account->name !== '' ? $account->name : ($connected->name ?? $account->kind->label())])->save();
                $this->audit->handle($workspace, AuditAction::ChannelAccountConnected, $account, ['kind' => $account->kind->value, 'name' => $account->name]);

                return $account;
            });
        } catch (UniqueConstraintViolationException $exception) {
            // Another request connected it in the meantime.
            $this->assertNotConnected($driver, $kind, $connected);

            throw $exception;
        }
    }

    /**
     * Refuse an account already connected, pointing the service back at it, as checking the new credentials moved its webhook.
     *
     * @throws ChannelConnectFailed
     */
    private function assertNotConnected(ChannelDriver $driver, ChannelKind $kind, ConnectedAccount $connected): void
    {
        $existing = ChannelAccount::query()->where('kind', $kind)->where('external_id', $connected->externalId)->where('app_key', $connected->appKey)->first();

        if (! $existing instanceof ChannelAccount) {
            return;
        }

        $url = route('hooks.channels', ['account' => $existing->id, 'secret' => $existing->webhook_secret]);
        rescue(function () use ($driver, $existing, $url): void {
            // Telegram's repoint keeps the updates waiting for the bot, which connecting would drop.
            if ($driver instanceof TelegramDriver) {
                $driver->repoint($existing, $url);

                return;
            }

            $driver->connect($existing, $url);
        });

        throw new ChannelConnectFailed("This {$kind->label()} account is already connected to a workspace. Disconnect it there first.");
    }
}
