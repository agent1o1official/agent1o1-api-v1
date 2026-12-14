<?php

declare(strict_types=1);

namespace App\Services\Channels\Drivers;

use App\Contracts\Channels\ChannelDriver;
use App\Contracts\Channels\PostsToPlaces;
use App\Contracts\Channels\RoutesByPayload;
use App\Data\Channels\Button;
use App\Data\Channels\ChannelCapabilities;
use App\Data\Channels\ConnectedAccount;
use App\Data\Channels\InboundMessage;
use App\Data\Channels\OutgoingMessage;
use App\Enums\Channels\ChannelKind;
use App\Enums\Channels\SlackStepStatus;
use App\Exceptions\Channels\ChannelConnectFailed;
use App\Exceptions\Channels\InvalidChannelSignature;
use App\Jobs\Channels\StartSlackStepJob;
use App\Models\Auth\User;
use App\Models\Channels\ChannelAccount;
use App\Models\Channels\ChannelConversation;
use App\Models\Channels\SlackWorkflowStep;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Slack: a member's own app (bot token and signing secret pasted, Events and Interactivity URLs pasted into it), or the platform app installed by OAuth, whose events all arrive at one URL and name their team.
 *
 * It reads direct messages, mentions, replies in a thread it already talks
 * in, and button presses; every call must carry Slack's signature, at most
 * five minutes old.
 */
final class SlackDriver implements ChannelDriver, PostsToPlaces, RoutesByPayload
{
    private const string API = 'https://slack.com/api/';

    private const int MAX_AGE_SECONDS = 300;

    /** Get the service it talks to. */
    public function kind(): ChannelKind
    {
        return ChannelKind::Slack;
    }

    /**
     * Get the validation rules for a member's own app.
     *
     * @return array<string, list<mixed>>
     */
    public function credentialRules(): array
    {
        return [
            'bot_token' => ['required', 'string', 'starts_with:xoxb-'],
            'signing_secret' => ['required', 'string', 'min:16'],
        ];
    }

    /** Check the bot token and learn the team and the bot's own user. */
    public function connect(ChannelAccount $account, string $webhookUrl): ConnectedAccount
    {
        try {
            $auth = $this->call($account->credential('bot_token') ?? '', 'auth.test');
        } catch (RuntimeException) {
            throw new ChannelConnectFailed('Slack refused the bot token. Copy the Bot User OAuth Token from your app again.');
        }

        $account->settings = [...$account->settings ?? [], 'bot_user_id' => Cast::string($auth->json('user_id'))];

        return new ConnectedAccount(Cast::string($auth->json('team_id')), Cast::string($auth->json('team')) ?: null);
    }

    /** Uninstall a platform install; a member's own app stays theirs to remove. */
    public function disconnect(ChannelAccount $account): void
    {
        if (($account->settings['platform'] ?? false) === true) {
            Http::asForm()->post(self::API.'apps.uninstall', ['client_id' => config('channels.slack.client_id'), 'client_secret' => config('channels.slack.client_secret'), 'token' => $account->credential('bot_token')]);
        }
    }

    /** Answer Slack's URL check on an account's own URL, once its signature holds. */
    public function handshake(Request $request, ChannelAccount $account): ?SymfonyResponse
    {
        if ($request->input('type') !== 'url_verification') {
            return null;
        }

        $this->verify($request, $this->secretFor($account));

        return new JsonResponse(['challenge' => $request->input('challenge')]);
    }

    /** Answer Slack's URL check on the platform app's shared URL. */
    public function platformHandshake(Request $request): ?SymfonyResponse
    {
        if ($request->input('type') !== 'url_verification') {
            return null;
        }

        $this->verify($request, Cast::string(config('channels.slack.signing_secret')));

        return new JsonResponse(['challenge' => $request->input('challenge')]);
    }

    /** Find a platform install by the team the event names. */
    public function accountFor(Request $request): ?ChannelAccount
    {
        $payload = $this->payload($request);
        $team = Cast::string($payload['team_id'] ?? Cast::array($payload['team'] ?? [])['id'] ?? null);

        return $team === '' ? null : ChannelAccount::query()->where('kind', ChannelKind::Slack)->where('external_id', $team)->where('settings->platform', true)->first();
    }

    /**
     * Read a message event or a button press.
     *
     * @return list<InboundMessage>
     */
    public function parse(Request $request, ChannelAccount $account): array
    {
        $this->verify($request, $this->secretFor($account));
        $payload = $this->payload($request);

        if (($payload['type'] ?? null) === 'block_actions') {
            return $this->buttonPress($payload);
        }

        $event = Cast::array($payload['event'] ?? []);

        if (($payload['type'] ?? null) === 'event_callback' && ($event['type'] ?? null) === 'function_executed') {
            $this->startStep($account, $event);

            return [];
        }

        if (($payload['type'] ?? null) !== 'event_callback' || ! $this->isForUs($account, $event)) {
            return [];
        }

        $channel = Cast::string($event['channel']);
        $thread = Cast::string($event['thread_ts'] ?? $event['ts']);
        $direct = ($event['channel_type'] ?? null) === 'im';
        $botUser = Cast::string($account->settings['bot_user_id'] ?? null);
        $text = $botUser === '' ? Cast::string($event['text'] ?? null) : str_replace("<@{$botUser}>", '', Cast::string($event['text'] ?? null));

        return [new InboundMessage(
            eventId: Cast::string($payload['event_id'] ?? $channel.':'.Cast::string($event['ts'])),
            externalUserId: Cast::string($event['user']),
            threadKey: $direct ? $channel : "{$channel}:{$thread}",
            text: trim((string) preg_replace('/[ \t]{2,}/u', ' ', $text)),
            externalMessageId: Cast::string($event['ts']),
            context: ['channel' => $channel, 'thread_ts' => $direct ? null : $thread],
        )];
    }

    /** Post a message, in its thread, with buttons as an actions block. */
    public function send(ChannelConversation $conversation, OutgoingMessage $message): string
    {
        $context = $conversation->context ?? [];
        $text = mb_substr($message->text, 0, $this->capabilities()->maxTextLength);
        $blocks = $message->buttons === [] ? null : [
            ['type' => 'section', 'text' => ['type' => 'mrkdwn', 'text' => mb_substr($text, 0, 3000)]],
            ['type' => 'actions', 'elements' => array_map(fn (Button $button): array => ['type' => 'button', 'text' => ['type' => 'plain_text', 'text' => mb_substr($button->label, 0, 75)], 'action_id' => substr($button->id, 0, 255), 'value' => substr($button->id, 0, 2000)], array_slice($message->buttons, 0, $this->capabilities()->maxButtons))],
        ];

        $response = $this->call($conversation->account->credential('bot_token') ?? '', 'chat.postMessage', array_filter([
            'channel' => Cast::string($context['channel'] ?? null),
            'thread_ts' => $context['thread_ts'] ?? null,
            'text' => $text,
            'blocks' => $blocks,
            'unfurl_links' => false,
        ], fn (mixed $value): bool => $value !== null));

        return Cast::string($response->json('ts'));
    }

    /** Get what Slack can show. */
    public function capabilities(): ChannelCapabilities
    {
        return new ChannelCapabilities(buttons: true, maxTextLength: 40000, maxButtons: 5, manualWebhook: true);
    }

    /**
     * Tell Slack a custom step finished with these outputs.
     *
     * @param  array<string, mixed>  $outputs
     */
    public function completeFunction(SlackWorkflowStep $step, array $outputs): void
    {
        $this->call($step->token ?? $step->account->credential('bot_token') ?? '', 'functions.completeSuccess', ['function_execution_id' => $step->function_execution_id, 'outputs' => $outputs]);
    }

    /** Tell Slack a custom step failed. */
    public function failFunction(SlackWorkflowStep $step, string $error): void
    {
        $this->call($step->token ?? $step->account->credential('bot_token') ?? '', 'functions.completeError', ['function_execution_id' => $step->function_execution_id, 'error' => mb_substr($error, 0, 500)]);
    }

    /** Find the workspace member a Slack user is, by the email Slack shares. */
    public function memberFor(ChannelAccount $account, string $slackUserId): ?User
    {
        try {
            $email = Cast::string($this->call($account->credential('bot_token') ?? '', 'users.info', ['user' => $slackUserId])->json('user.profile.email'));
        } catch (RuntimeException) {
            return null;
        }

        $user = $email === '' ? null : User::query()->where('email', $email)->first();

        return $user instanceof User && $account->workspace->roleOf($user) !== null ? $user : null;
    }

    /**
     * Exchange an OAuth code for the platform app's install in a team.
     *
     * @return array{team_id: string, team_name: ?string, bot_token: string, bot_user_id: ?string}
     */
    public function exchangeCode(string $code, string $redirectUri): array
    {
        $response = Http::asForm()->post(self::API.'oauth.v2.access', ['client_id' => config('channels.slack.client_id'), 'client_secret' => config('channels.slack.client_secret'), 'code' => $code, 'redirect_uri' => $redirectUri]);

        if ($response->json('ok') !== true) {
            throw new ChannelConnectFailed('Slack refused the install: '.Cast::string($response->json('error')));
        }

        return [
            'team_id' => Cast::string($response->json('team.id')),
            'team_name' => is_string($response->json('team.name')) ? $response->json('team.name') : null,
            'bot_token' => Cast::string($response->json('access_token')),
            'bot_user_id' => is_string($response->json('bot_user_id')) ? $response->json('bot_user_id') : null,
        ];
    }

    /**
     * Record a custom step Slack ran, once, and start it on the queue.
     *
     * @param  array<mixed>  $event
     */
    private function startStep(ChannelAccount $account, array $event): void
    {
        $executionId = Cast::string($event['function_execution_id'] ?? null);
        $callbackId = Cast::string(Cast::array($event['function'] ?? [])['callback_id'] ?? null);

        if ($executionId === '' || $callbackId === '') {
            return;
        }

        $step = SlackWorkflowStep::query()->firstOrCreate(['function_execution_id' => $executionId], [
            'account_id' => $account->id,
            'callback_id' => $callbackId,
            'inputs' => Cast::array($event['inputs'] ?? []),
            'token' => is_string($event['bot_access_token'] ?? null) ? $event['bot_access_token'] : null,
            'status' => SlackStepStatus::Running,
        ]);

        if ($step->wasRecentlyCreated) {
            dispatch(new StartSlackStepJob($step->id));
        }
    }

    /**
     * Decide whether an event is a person writing to the bot: a DM, a mention, or a reply in a thread it already talks in.
     *
     * @param  array<mixed>  $event
     */
    private function isForUs(ChannelAccount $account, array $event): bool
    {
        if (isset($event['bot_id']) || (isset($event['subtype']) && $event['subtype'] !== 'file_share') || ! isset($event['user'], $event['channel'], $event['ts'])) {
            return false;
        }

        if (($event['type'] ?? null) === 'app_mention') {
            return true;
        }

        if (($event['type'] ?? null) !== 'message') {
            return false;
        }

        if (($event['channel_type'] ?? null) === 'im') {
            return true;
        }

        $botUser = Cast::string($account->settings['bot_user_id'] ?? null);

        if ($botUser !== '' && str_contains(Cast::string($event['text'] ?? null), "<@{$botUser}>")) {
            return false;
        }

        return isset($event['thread_ts']) && $account->conversations()->where('thread_key', Cast::string($event['channel']).':'.Cast::string($event['thread_ts']))->exists();
    }

    /**
     * Read a button press.
     *
     * @param  array<mixed>  $payload
     *
     * @return list<InboundMessage>
     */
    private function buttonPress(array $payload): array
    {
        $action = Cast::array(Cast::rows($payload['actions'] ?? [])[0] ?? []);
        $container = Cast::array($payload['container'] ?? []);
        $channel = Cast::string($container['channel_id'] ?? Cast::array($payload['channel'] ?? [])['id'] ?? null);
        $thread = isset($container['thread_ts']) ? Cast::string($container['thread_ts']) : null;
        $direct = str_starts_with($channel, 'D');

        return [new InboundMessage(
            eventId: 'action:'.Cast::string($payload['trigger_id'] ?? $action['action_ts'] ?? null),
            externalUserId: Cast::string(Cast::array($payload['user'] ?? [])['id'] ?? null),
            threadKey: $direct || $thread === null ? $channel : "{$channel}:{$thread}",
            text: '',
            buttonId: Cast::string($action['value'] ?? $action['action_id'] ?? null),
            context: ['channel' => $channel, 'thread_ts' => $direct ? null : $thread],
        )];
    }

    /**
     * Get an event's body: JSON for events, a form field for interactivity.
     *
     * @return array<mixed>
     */
    private function payload(Request $request): array
    {
        $form = $request->input('payload');

        if (is_string($form)) {
            $decoded = json_decode($form, true);

            return is_array($decoded) ? $decoded : [];
        }

        return $request->all();
    }

    /** Get the secret an account's events are signed with. */
    private function secretFor(ChannelAccount $account): string
    {
        return ($account->settings['platform'] ?? false) === true ? Cast::string(config('channels.slack.signing_secret')) : ($account->credential('signing_secret') ?? '');
    }

    /** Refuse a call Slack didn't sign, or signed too long ago. */
    private function verify(Request $request, string $secret): void
    {
        $timestamp = Cast::string($request->header('X-Slack-Request-Timestamp'));
        $signature = Cast::string($request->header('X-Slack-Signature'));

        if ($secret === '' || $timestamp === '' || abs(time() - (int) $timestamp) > self::MAX_AGE_SECONDS || ! hash_equals('v0='.hash_hmac('sha256', "v0:{$timestamp}:{$request->getContent()}", $secret), $signature)) {
            throw new InvalidChannelSignature;
        }
    }

    /**
     * Call the Web API, refusing what it didn't accept.
     *
     * @param  array<string, mixed>  $parameters
     */
    private function call(string $token, string $method, array $parameters = []): Response
    {
        try {
            $response = Http::withToken($token)->timeout(15)->asJson()->post(self::API.$method, $parameters);
        } catch (ConnectionException) {
            throw new RuntimeException("Slack couldn't be reached ({$method}).");
        }

        if ($response->json('ok') !== true) {
            throw new RuntimeException("Slack refused {$method}: ".Cast::string($response->json('error') ?? "HTTP {$response->status()}"));
        }

        return $response;
    }

    /**
     * List the public and private channels the app can see.
     *
     * @return list<array{id: string, name: string, type: string, is_member: bool}>
     */
    public function places(ChannelAccount $account): array
    {
        $response = $this->call($account->credential('bot_token') ?? '', 'conversations.list', ['types' => 'public_channel,private_channel', 'exclude_archived' => true, 'limit' => 500]);

        return array_map(fn (array $channel): array => [
            'id' => Cast::string($channel['id'] ?? null),
            'name' => '#'.Cast::string($channel['name'] ?? null),
            'type' => ($channel['is_private'] ?? false) === true ? 'private_channel' : 'channel',
            'is_member' => ($channel['is_member'] ?? false) === true,
        ], Cast::rows($response->json('channels')));
    }

    /**
     * Start in a channel; the first post opens the thread replies continue in.
     *
     * @return array{thread_key: string, context: array<string, mixed>}
     */
    public function startAt(ChannelAccount $account, string $place): array
    {
        return ['thread_key' => "{$place}:pending:".Str::uuid7(), 'context' => ['channel' => $place, 'opens_thread' => true]];
    }

    /**
     * Thread on the first post of a conversation the app started, so replies to it reach the same conversation.
     *
     * @return ?array{thread_key: string, context: array<string, mixed>}
     */
    public function afterFirstPost(ChannelConversation $conversation, string $postedId): ?array
    {
        $context = $conversation->context ?? [];

        if ($postedId === '' || ($context['opens_thread'] ?? false) !== true) {
            return null;
        }

        return ['thread_key' => Cast::string($context['channel'] ?? null).":{$postedId}", 'context' => [...array_diff_key($context, ['opens_thread' => true]), 'thread_ts' => $postedId]];
    }
}
