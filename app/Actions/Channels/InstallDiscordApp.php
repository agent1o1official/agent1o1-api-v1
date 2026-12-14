<?php

declare(strict_types=1);

namespace App\Actions\Channels;

use App\Actions\Workspaces\RecordAuditEvent;
use App\Enums\Channels\ChannelKind;
use App\Enums\Workspaces\AuditAction;
use App\Exceptions\Channels\ChannelConnectFailed;
use App\Models\Auth\User;
use App\Models\Channels\ChannelAccount;
use App\Models\Workspaces\Workspace;
use App\Services\Channels\ChannelAvailability;
use App\Services\Channels\Drivers\DiscordDriver;
use Illuminate\Support\Str;

/** Save the platform Discord app's install in a server as the workspace's account; a server another workspace installed is refused. */
final readonly class InstallDiscordApp
{
    public function __construct(
        private ChannelAvailability $availability,
        private DiscordDriver $discord,
        private RecordAuditEvent $audit,
    ) {}

    /**
     * Install it.
     *
     * @throws ChannelConnectFailed
     */
    public function handle(Workspace $workspace, User $user, string $code, string $redirectUri): ChannelAccount
    {
        $this->availability->assertCanConnect(ChannelKind::Discord, $workspace);
        $guild = $this->discord->install($code, $redirectUri);
        $existing = ChannelAccount::query()->where('kind', ChannelKind::Discord)->where('external_id', $guild['id'])->first();

        if ($existing instanceof ChannelAccount && $existing->workspace_id !== $workspace->id) {
            throw new ChannelConnectFailed('This Discord server is already connected to another workspace.');
        }

        $account = $existing ?? new ChannelAccount(['workspace_id' => $workspace->id, 'kind' => ChannelKind::Discord, 'external_id' => $guild['id'], 'webhook_secret' => Str::random(64), 'created_by' => $user->id]);
        $account->forceFill(['name' => $guild['name'] !== '' ? $guild['name'] : 'Discord'])->save();

        $this->audit->handle($workspace, AuditAction::ChannelAccountConnected, $account, ['kind' => 'discord', 'name' => $account->name]);

        return $account;
    }
}
