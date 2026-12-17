<?php

declare(strict_types=1);

namespace App\Services\Channels\Slack;

use App\Models\Channels\ChannelAccount;
use Illuminate\Support\Str;

/**
 * The manifest a member pastes into Slack for their own Slack app, so it comes with the scopes and events agents use.
 *
 * Without an account it is the app to create and install, which gives the bot token and signing secret to connect
 * with; once connected, the account's manifest adds where Slack sends events and button presses, to paste into the
 * app's manifest in place of the first. Scopes don't change between them, so the app needn't be installed again.
 */
final class SlackAppManifest
{
    public const array BOT_EVENTS = ['app_mention', 'message.channels', 'message.groups', 'message.im', 'message.mpim', 'assistant_thread_started', 'link_shared'];

    /**
     * Build it.
     *
     * @return array<string, mixed>
     */
    public function for(string $name, ?ChannelAccount $account = null): array
    {
        $name = Str::limit(trim($name) === '' ? 'Agent' : trim($name), 35, '');
        $description = Str::limit("{$name}, an AI agent on ".config()->string('mail.brand.name', 'Agent1o1').'.', 140, '');
        $domain = parse_url(config()->string('app.frontend_url'), PHP_URL_HOST);
        $url = $account instanceof ChannelAccount ? route('hooks.channels', ['account' => $account->id, 'secret' => $account->webhook_secret]) : null;

        return [
            'display_information' => ['name' => $name, 'description' => $description],
            'features' => array_filter([
                'app_home' => ['home_tab_enabled' => false, 'messages_tab_enabled' => true, 'messages_tab_read_only_enabled' => false],
                'bot_user' => ['display_name' => Str::limit(Str::slug($name) ?: 'agent', 80, ''), 'always_online' => true],
                'assistant_view' => ['assistant_description' => $description],
                'unfurl_domains' => is_string($domain) && $domain !== '' && $domain !== 'localhost' ? [$domain] : null,
            ]),
            'oauth_config' => ['scopes' => ['bot' => $this->scopes()]],
            'settings' => array_filter([
                'event_subscriptions' => $url === null ? null : ['request_url' => $url, 'bot_events' => self::BOT_EVENTS],
                'interactivity' => $url === null ? null : ['is_enabled' => true, 'request_url' => $url],
                'org_deploy_enabled' => false,
                'socket_mode_enabled' => false,
                'token_rotation_enabled' => false,
            ], fn (mixed $value): bool => $value !== null),
        ];
    }

    /**
     * Get the bot scopes: the platform app's, less its slash command, which a member's own app has no address for.
     *
     * @return list<string>
     */
    private function scopes(): array
    {
        return array_values(array_filter(array_map(trim(...), explode(',', config()->string('channels.slack.scopes', ''))), fn (string $scope): bool => $scope !== '' && $scope !== 'commands'));
    }
}
