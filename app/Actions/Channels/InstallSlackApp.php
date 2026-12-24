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
use App\Services\Channels\Drivers\SlackDriver;
use Illuminate\Support\Str;

/** Save the platform Slack app's install in a team as the workspace's account; a team another workspace installed is refused, a reinstall refreshes the token. */
final readonly class InstallSlackApp
{
    public function __construct(
        private ChannelAvailability $availability,
        private SlackDriver $slack,
        private RecordAuditEvent $audit,
    ) {}

    /**
     * Install it.
     *
     * @throws ChannelConnectFailed
     */
    public function handle(Workspace $workspace, User $user, string $code, string $redirectUri): ChannelAccount
    {
        $this->availability->assertCanConnect(ChannelKind::Slack, $workspace);
        $install = $this->slack->exchangeCode($code, $redirectUri);
        $existing = ChannelAccount::query()->where('kind', ChannelKind::Slack)->where('external_id', $install['team_id'])->where('app_key', '')->first();

        if ($existing instanceof ChannelAccount && $existing->workspace_id !== $workspace->id) {
            throw new ChannelConnectFailed('This Slack team is already connected to another workspace.');
        }

        $account = $existing ?? new ChannelAccount(['workspace_id' => $workspace->id, 'kind' => ChannelKind::Slack, 'external_id' => $install['team_id'], 'webhook_secret' => Str::random(64), 'created_by' => $user->id]);
        $account->forceFill([
            'name' => $install['team_name'] ?? 'Slack',
            'credentials' => ['bot_token' => $install['bot_token']],
            'settings' => [...$account->settings ?? [], 'platform' => true, 'bot_user_id' => $install['bot_user_id']],
        ])->save();

        $this->audit->handle($workspace, AuditAction::ChannelAccountConnected, $account, ['kind' => 'slack', 'name' => $account->name]);

        return $account;
    }
}
