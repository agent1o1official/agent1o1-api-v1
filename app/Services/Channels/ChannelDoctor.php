<?php

declare(strict_types=1);

namespace App\Services\Channels;

use Illuminate\Support\Facades\Schema;

/**
 * Check this server is set up for the channels: each platform app's keys, the addresses to paste into each platform,
 * and the queue and tables they need.
 *
 * It reads settings only, so it is safe anywhere. A channel with none of its keys is simply off; one with only
 * some of them is half set up, which is a problem.
 */
final class ChannelDoctor
{
    /**
     * Check every channel.
     *
     * @return list<array{channel: string, status: string, missing: list<string>, endpoints: array<string, string>, notes: list<string>}>
     */
    public function checks(): array
    {
        return [
            $this->check('Slack (platform app)', 'channels.slack', ['client_id', 'client_secret', 'signing_secret'], [
                'Event Subscriptions and Interactivity URL' => route('hooks.channels.platform', ['kind' => 'slack']),
                'OAuth redirect URL' => route('hooks.channels.slack-oauth'),
            ]),
            $this->check('Discord', 'channels.discord', ['application_id', 'public_key', 'bot_token', 'client_secret'], [
                'Interactions endpoint URL' => route('hooks.channels.platform', ['kind' => 'discord']),
                'OAuth redirect URL' => route('hooks.channels.discord-oauth'),
            ]),
            $this->check('Microsoft Teams', 'channels.teams', ['app_id', 'app_password'], [
                'Messaging endpoint' => route('hooks.channels.platform', ['kind' => 'teams']),
            ]),
            $this->check('Email', 'channels.email', ['inbound_domain', 'inbound_token'], [
                'Inbound mail webhook' => route('hooks.channels.platform', ['kind' => 'email']),
            ], blank(config('channels.email.authserv_id')) ? ['No CHANNELS_EMAIL_AUTHSERV_ID: senders are proven by Received-SPF alone.'] : []),
            $this->check('Push to iPhone (APNs)', 'channels.push.apns', ['team_id', 'key_id', 'private_key', 'bundle_id']),
            $this->check('Push to Android (FCM)', 'channels.push.fcm', ['project_id', 'service_account']),
            $this->check('Public chat pages', 'channels.web', ['turnstile_secret'], [], blank(config('channels.web.turnstile_secret')) ? ['No Turnstile secret: visitors are not asked to prove they are human.'] : [], optional: true),
        ];
    }

    /**
     * List what the server itself lacks for channels to work.
     *
     * @return list<string>
     */
    public function problems(): array
    {
        $problems = [];

        if (app()->isProduction() && config('queue.default') === 'sync') {
            $problems[] = 'The queue runs inline (QUEUE_CONNECTION=sync): replies would hold up the webhooks that bring messages in.';
        }

        foreach (['channel_accounts', 'channel_conversations', 'channel_messages'] as $table) {
            if (! Schema::hasTable($table)) {
                $problems[] = "The {$table} table is missing: run the migrations.";
            }
        }

        return $problems;
    }

    /**
     * Check one channel's keys.
     *
     * @param  list<string>  $keys
     * @param  array<string, string>  $endpoints
     * @param  list<string>  $notes
     *
     * @return array{channel: string, status: string, missing: list<string>, endpoints: array<string, string>, notes: list<string>}
     */
    private function check(string $channel, string $prefix, array $keys, array $endpoints = [], array $notes = [], bool $optional = false): array
    {
        $missing = array_values(array_filter($keys, fn (string $key): bool => blank(config("{$prefix}.{$key}"))));
        $status = match (true) {
            $missing === [] => 'ok',
            $optional, count($missing) === count($keys) => 'off',
            default => 'incomplete',
        };

        return ['channel' => $channel, 'status' => $status, 'missing' => $missing, 'endpoints' => $status === 'off' && ! $optional ? [] : $endpoints, 'notes' => $status === 'off' && ! $optional ? [] : $notes];
    }
}
