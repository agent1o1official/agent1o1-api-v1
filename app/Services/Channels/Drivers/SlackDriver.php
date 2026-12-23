<?php

declare(strict_types=1);

namespace App\Services\Channels\Drivers;

use App\Contracts\Channels\AcknowledgesEvents;
use App\Contracts\Channels\ChannelDriver;
use App\Contracts\Channels\DownloadsFiles;
use App\Contracts\Channels\EditsMessages;
use App\Contracts\Channels\IdentifiesMembers;
use App\Contracts\Channels\PostsToPlaces;
use App\Contracts\Channels\ReadsThreads;
use App\Contracts\Channels\RoutesByPayload;
use App\Contracts\Channels\ShowsActivity;
use App\Contracts\Channels\StreamsMessages;
use App\Data\Channels\Button;
use App\Data\Channels\ChannelCapabilities;
use App\Data\Channels\ChannelFile;
use App\Data\Channels\ConnectedAccount;
use App\Data\Channels\InboundMessage;
use App\Data\Channels\LinkPreview;
use App\Data\Channels\OutgoingMessage;
use App\Data\Channels\ThreadMessage;
use App\Enums\Channels\ChannelAccountStatus;
use App\Enums\Channels\ChannelKind;
use App\Enums\Channels\SlackStepStatus;
use App\Exceptions\Channels\ChannelConnectFailed;
use App\Exceptions\Channels\InvalidChannelSignature;
use App\Jobs\Channels\StartSlackStepJob;
use App\Jobs\Channels\TouchSlackJob;
use App\Models\Auth\User;
use App\Models\Channels\ChannelAccount;
use App\Models\Channels\ChannelConversation;
use App\Models\Channels\SlackWorkflowStep;
use App\Services\Channels\LinkPreviews;
use App\Services\Channels\Slack\SlackFormat;
use App\Services\Integrations\Nodes\Cast;
use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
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
final class SlackDriver implements AcknowledgesEvents, ChannelDriver, DownloadsFiles, EditsMessages, IdentifiesMembers, PostsToPlaces, ReadsThreads, RoutesByPayload, ShowsActivity, StreamsMessages
{
    private const string API = 'https://slack.com/api/';

    private const int MAX_AGE_SECONDS = 300;

    private const int THREAD_PAGE_SIZE = 200;

    private const int MAX_THREAD_PAGES = 5;

    private const int MAX_EARLIER_MESSAGES = 20;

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

        $botUser = Cast::string($auth->json('user_id'));
        $account->settings = [...$account->settings ?? [], 'bot_user_id' => $botUser];

        return new ConnectedAccount(Cast::string($auth->json('team_id')), Cast::string($auth->json('team')) ?: null, $botUser);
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

        if (isset($payload['command'])) {
            return $this->command($payload);
        }

        $event = Cast::array($payload['event'] ?? []);

        if (($payload['type'] ?? null) === 'event_callback' && ($event['type'] ?? null) === 'function_executed') {
            $this->startStep($account, $event);

            return [];
        }

        if (($payload['type'] ?? null) === 'event_callback' && in_array($event['type'] ?? null, ['link_shared', 'assistant_thread_started'], true)) {
            $panel = Cast::array($event['assistant_thread'] ?? []);

            if ($panel !== []) {
                Cache::put($this->panelKey($account, Cast::string($panel['channel_id'] ?? null), Cast::string($panel['thread_ts'] ?? null)), true, now()->addDays(30));
            }

            dispatch(new TouchSlackJob($account->id, $event));

            return [];
        }

        if (($payload['type'] ?? null) !== 'event_callback' || ! $this->isForUs($account, $event)) {
            return [];
        }

        $channel = Cast::string($event['channel']);
        $thread = Cast::string($event['thread_ts'] ?? $event['ts']);
        $inPanel = isset($event['thread_ts']) && Cache::has($this->panelKey($account, $channel, $thread));
        $direct = ($event['channel_type'] ?? null) === 'im' && ! $inPanel;

        if ($inPanel) {
            dispatch(new TouchSlackJob($account->id, $event));
        }

        $botUser = Cast::string($account->settings['bot_user_id'] ?? null);
        $text = $botUser === '' ? Cast::string($event['text'] ?? null) : str_replace("<@{$botUser}>", '', Cast::string($event['text'] ?? null));

        return [new InboundMessage(
            eventId: Cast::string($payload['event_id'] ?? $channel.':'.Cast::string($event['ts'])),
            externalUserId: Cast::string($event['user']),
            threadKey: $direct ? $channel : "{$channel}:{$thread}",
            text: trim((string) preg_replace('/[ \t]{2,}/u', ' ', $text)),
            externalMessageId: Cast::string($event['ts']),
            context: ['channel' => $channel, 'thread_ts' => $direct ? null : $thread, 'user_id' => Cast::string($event['user']), 'team_id' => Cast::string($payload['team_id'] ?? $event['team'] ?? null)],
            files: array_values(array_map(fn (array $file): ChannelFile => new ChannelFile(Cast::string($file['url_private_download'] ?? $file['url_private'] ?? ''), Cast::string($file['name'] ?? 'file'), isset($file['mimetype']) ? Cast::string($file['mimetype']) : null, isset($file['size']) ? Cast::int($file['size']) : null), array_filter(Cast::rows($event['files'] ?? []), fn (array $file): bool => isset($file['url_private_download']) || isset($file['url_private'])))),
        )];
    }

    /** Fetch a file shared with the app, only ever sending the token to Slack. */
    public function download(ChannelAccount $account, ChannelFile $file): string
    {
        if (parse_url($file->ref, PHP_URL_SCHEME) !== 'https' || parse_url($file->ref, PHP_URL_HOST) !== 'files.slack.com') {
            throw new RuntimeException('That file isn\'t kept by Slack.');
        }

        $response = Http::withToken($account->credential('bot_token') ?? '')->withoutRedirecting()->timeout(30)->get($file->ref);

        return $response->successful() ? $response->body() : throw new RuntimeException("Slack wouldn't give the file: HTTP {$response->status()}.");
    }

    /**
     * Answer the call: a slash command with a note only its sender sees, how to use it when it came with nothing.
     *
     * @param  list<InboundMessage>  $messages
     */
    public function acknowledge(Request $request, array $messages): JsonResponse
    {
        $command = Cast::string($request->input('command'));

        return match (true) {
            $command === '' => new JsonResponse(['ok' => true]),
            $messages === [] => new JsonResponse(['response_type' => 'ephemeral', 'text' => "Ask anything: `{$command} what's on today?`\nSee who can answer here: `{$command} agents`\nPick who answers here: `{$command} use Sales bot`, and `{$command} clear` to go back."]),
            default => new JsonResponse(['response_type' => 'ephemeral', 'text' => 'On it: '.mb_substr($messages[0]->text, 0, 500)]),
        };
    }

    /** Post a message, in its thread, with buttons as an actions block. */
    public function send(ChannelConversation $conversation, OutgoingMessage $message): string
    {
        $context = $conversation->context ?? [];
        $written = mb_substr($message->text, 0, $this->capabilities()->maxTextLength);
        $isLong = $message->buttons === [] && mb_strlen($written) >= config()->integer('channels.slack.canvas_min_chars', 4000);
        $text = ($isLong ? $this->asCanvas($conversation->account, Cast::string($context['channel'] ?? null), $written) : null) ?? SlackFormat::mrkdwn($written);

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

    /** Change a message's text; a long one becomes a canvas, as when it is sent. */
    public function edit(ChannelConversation $conversation, string $messageId, string $text): void
    {
        $channel = Cast::string(($conversation->context ?? [])['channel'] ?? null);
        $finished = ! str_ends_with($text, ' …');
        $canvas = $finished && mb_strlen($text) >= config()->integer('channels.slack.canvas_min_chars', 4000) ? $this->asCanvas($conversation->account, $channel, $text) : null;

        $this->call($conversation->account->credential('bot_token') ?? '', 'chat.update', ['channel' => $channel, 'ts' => $messageId, 'text' => mb_substr($canvas ?? SlackFormat::mrkdwn($text), 0, $this->capabilities()->maxTextLength)]);
    }

    /**
     * Start a streamed reply in the conversation's thread; null where Slack can't stream: off, outside a thread, or a channel whose asker isn't known.
     */
    public function startStream(ChannelConversation $conversation, string $text): ?string
    {
        $context = $conversation->context ?? [];
        $channel = Cast::string($context['channel'] ?? null);
        $thread = Cast::string($context['thread_ts'] ?? null);
        $recipient = str_starts_with($channel, 'D') ? [] : array_filter(['recipient_user_id' => Cast::string($context['user_id'] ?? null), 'recipient_team_id' => Cast::string($context['team_id'] ?? null)], fn (string $value): bool => $value !== '');

        if (! config()->boolean('channels.slack.native_streaming', true) || $thread === '' || (! str_starts_with($channel, 'D') && count($recipient) < 2)) {
            return null;
        }

        $ts = Cast::string($this->call($conversation->account->credential('bot_token') ?? '', 'chat.startStream', ['channel' => $channel, 'thread_ts' => $thread, 'markdown_text' => $text, ...$recipient])->json('ts'));

        return $ts === '' ? null : $ts;
    }

    /** Add words to a streamed reply. */
    public function appendStream(ChannelConversation $conversation, string $streamId, string $text): void
    {
        $this->call($conversation->account->credential('bot_token') ?? '', 'chat.appendStream', ['channel' => Cast::string(($conversation->context ?? [])['channel'] ?? null), 'ts' => $streamId, 'markdown_text' => $text]);
    }

    /** End a streamed reply, adding its last words. */
    public function stopStream(ChannelConversation $conversation, string $streamId, string $text = ''): void
    {
        $this->call($conversation->account->credential('bot_token') ?? '', 'chat.stopStream', array_filter(['channel' => Cast::string(($conversation->context ?? [])['channel'] ?? null), 'ts' => $streamId, 'markdown_text' => $text], fn (string $value): bool => $value !== ''));
    }

    /**
     * Show cards for the app's links shared in a channel.
     *
     * @param  array<array-key, mixed>  $event
     */
    public function previewLinks(ChannelAccount $account, array $event, LinkPreviews $previews): void
    {
        $unfurls = [];

        foreach (Cast::rows($event['links'] ?? []) as $link) {
            $url = Cast::string($link['url'] ?? null);
            $preview = $previews->for($account->workspace, $url);

            if ($preview instanceof LinkPreview) {
                $unfurls[$url] = ['blocks' => [
                    ['type' => 'section', 'text' => ['type' => 'mrkdwn', 'text' => "*<{$url}|".SlackFormat::escape($preview->title).'>*'.($preview->description === null ? '' : "\n".SlackFormat::escape(Str::limit($preview->description, 200)))]],
                    ['type' => 'context', 'elements' => [['type' => 'mrkdwn', 'text' => SlackFormat::escape($preview->kind)]]],
                ]];
            }
        }

        if ($unfurls !== []) {
            $this->call($account->credential('bot_token') ?? '', 'chat.unfurl', ['channel' => Cast::string($event['channel'] ?? null), 'ts' => Cast::string($event['message_ts'] ?? null), 'unfurls' => $unfurls]);
        }
    }

    /**
     * Offer something to ask when someone opens a chat in Slack's Agents panel.
     *
     * @param  array<array-key, mixed>  $event
     */
    public function greet(ChannelAccount $account, array $event): void
    {
        $thread = Cast::array($event['assistant_thread'] ?? []);
        $prompts = array_map(fn (string $prompt): array => ['title' => $prompt, 'message' => $prompt], array_slice(Cast::strings(is_array($account->settings['suggested_prompts'] ?? null) ? $account->settings['suggested_prompts'] : ['What can you help me with?']), 0, 4));

        $this->call($account->credential('bot_token') ?? '', 'assistant.threads.setSuggestedPrompts', ['channel_id' => Cast::string($thread['channel_id'] ?? null), 'thread_ts' => Cast::string($thread['thread_ts'] ?? null), 'prompts' => $prompts]);
    }

    /**
     * Show that an answer is on its way in the Agents panel, and title a new chat by its first message.
     *
     * @param  array<array-key, mixed>  $event
     */
    public function showThinking(ChannelAccount $account, array $event): void
    {
        $token = $account->credential('bot_token') ?? '';
        $thread = ['channel_id' => Cast::string($event['channel'] ?? null), 'thread_ts' => Cast::string($event['thread_ts'] ?? null)];
        $title = Str::limit(Str::squish(Cast::string($event['text'] ?? null)), 60);

        $this->call($token, 'assistant.threads.setStatus', [...$thread, 'status' => 'is thinking…']);

        if ($title !== '' && Cache::add($this->panelKey($account, $thread['channel_id'], $thread['thread_ts']).':titled', true, now()->addDays(30))) {
            $this->call($token, 'assistant.threads.setTitle', [...$thread, 'title' => $title]);
        }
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
            $email = Cast::string($this->read($account->credential('bot_token') ?? '', 'users.info', ['user' => $slackUserId])->json('user.profile.email'));
        } catch (RuntimeException) {
            return null;
        }

        $user = $email === '' ? null : User::query()->where('email', Str::lower($email))->whereNotNull('email_verified_at')->first();

        return $user instanceof User && $account->workspace->isMember($user) ? $user : null;
    }

    /** React with 👀 to the message that was picked up; the Agents panel shows its own "is thinking…" instead. */
    public function showPickedUp(ChannelConversation $conversation, InboundMessage $inbound): void
    {
        $channel = Cast::string($conversation->context['channel'] ?? null);
        $thread = $conversation->context['thread_ts'] ?? null;

        if ($channel === '' || ($inbound->externalMessageId ?? '') === '' || (is_string($thread) && Cache::has($this->panelKey($conversation->account, $channel, $thread)))) {
            return;
        }

        $this->call($conversation->account->credential('bot_token') ?? '', 'reactions.add', ['channel' => $channel, 'timestamp' => $inbound->externalMessageId, 'name' => 'eyes']);
    }

    /** Find the workspace member who sent a message, by their Slack profile email. */
    public function memberOf(ChannelAccount $account, InboundMessage $inbound): ?User
    {
        return $inbound->externalUserId === '' ? null : $this->memberFor($account, $inbound->externalUserId);
    }

    /**
     * Get the last messages of a channel's thread before this one, oldest first.
     *
     * @return list<ThreadMessage>
     */
    public function earlierInThread(ChannelConversation $conversation, InboundMessage $inbound): array
    {
        $channel = Cast::string($inbound->context['channel'] ?? null);
        $thread = Cast::string($inbound->context['thread_ts'] ?? null);
        $asked = $inbound->externalMessageId ?? '';

        if ($channel === '' || $thread === '' || $asked === '' || $thread === $asked || str_starts_with($channel, 'D')) {
            return [];
        }

        $token = $conversation->account->credential('bot_token') ?? '';
        $messages = [];
        $cursor = '';

        // Slack gives a thread from its start, so the latest messages are on its last page.
        for ($page = 0; $page < self::MAX_THREAD_PAGES; $page++) {
            $response = $this->read($token, 'conversations.replies', ['channel' => $channel, 'ts' => $thread, 'latest' => $asked, 'limit' => self::THREAD_PAGE_SIZE, ...($cursor === '' ? [] : ['cursor' => $cursor])]);
            $messages = array_slice([...$messages, ...array_filter(Cast::rows($response->json('messages')), fn (array $message): bool => Cast::string($message['ts'] ?? null) !== $asked && trim(Cast::string($message['text'] ?? null)) !== '')], -self::MAX_EARLIER_MESSAGES);
            $cursor = Cast::string($response->json('response_metadata.next_cursor'));

            if ($cursor === '') {
                break;
            }
        }

        return array_map(fn (array $message): ThreadMessage => new ThreadMessage(isset($message['bot_id']) || ! isset($message['user']) ? 'a bot' : '<@'.Cast::string($message['user']).'>', trim(Cast::string($message['text'] ?? null))), $messages);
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

        $thread = isset($event['thread_ts']) ? $account->conversations()->where('thread_key', Cast::string($event['channel']).':'.Cast::string($event['thread_ts']))->first() : null;

        return $thread !== null && ! $this->isForAnotherApp($account, $thread, Cast::string($event['text'] ?? null));
    }

    /** Determine whether a reply in a thread is for another connected app of the same Slack team: one it mentions, or the last one spoken to there. */
    private function isForAnotherApp(ChannelAccount $account, ChannelConversation $thread, string $text): bool
    {
        $others = ChannelAccount::query()
            ->where('kind', ChannelKind::Slack)
            ->where('external_id', $account->external_id)
            ->where('status', ChannelAccountStatus::Active)
            ->whereKeyNot($account->id)
            ->get();

        if ($others->contains(fn (ChannelAccount $other): bool => $this->mentions($text, Cast::string($other->settings['bot_user_id'] ?? null)))) {
            return true;
        }

        return $others->isNotEmpty() && ChannelConversation::query()
            ->whereIn('account_id', $others->modelKeys())
            ->where('thread_key', $thread->thread_key)
            ->where('last_inbound_at', '>', $thread->last_inbound_at)
            ->exists();
    }

    /** Determine whether a message mentions a Slack user. */
    private function mentions(string $text, string $userId): bool
    {
        return $userId !== '' && (str_contains($text, "<@{$userId}>") || str_contains($text, "<@{$userId}|"));
    }

    /**
     * Read a slash command as a message; the answer opens a thread in the channel, so replies carry on.
     *
     * @param  array<mixed>  $payload
     *
     * @return list<InboundMessage>
     */
    private function command(array $payload): array
    {
        $channel = Cast::string($payload['channel_id'] ?? null);
        $text = trim(Cast::string($payload['text'] ?? null));
        $user = Cast::string($payload['user_id'] ?? null);

        if ($channel === '' || $user === '' || $text === '' || mb_strtolower($text) === 'help') {
            return [];
        }

        $id = Cast::string($payload['trigger_id'] ?? null);
        $direct = str_starts_with($channel, 'D');

        return [new InboundMessage(
            eventId: "command:{$id}",
            externalUserId: $user,
            threadKey: $direct ? $channel : "{$channel}:command:{$id}",
            text: $text,
            context: $direct ? ['channel' => $channel, 'thread_ts' => null] : ['channel' => $channel, 'opens_thread' => true],
        )];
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
            context: ['channel' => $channel, 'thread_ts' => $direct ? null : $thread, 'user_id' => Cast::string(Cast::array($payload['user'] ?? [])['id'] ?? null), 'team_id' => Cast::string(Cast::array($payload['team'] ?? [])['id'] ?? null)],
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

    /** Put a long answer in a canvas and get its opening with a link to the rest; null when Slack won't, which free plans don't. */
    private function asCanvas(ChannelAccount $account, string $channel, string $text): ?string
    {
        $token = $account->credential('bot_token') ?? '';
        $title = Str::limit(trim(ltrim(Str::before(trim($text), "\n"), '# ')), 80);

        try {
            $canvas = Cast::string($this->call($token, 'canvases.create', ['title' => $title, 'document_content' => ['type' => 'markdown', 'markdown' => $text]])->json('canvas_id'));
            $this->call($token, 'canvases.access.set', ['canvas_id' => $canvas, 'access_level' => 'read', 'channel_ids' => [$channel]]);
            $link = Cast::string($this->read($token, 'files.info', ['file' => $canvas])->json('file.permalink'));
        } catch (RuntimeException) {
            return null;
        }

        return $link === '' ? null : SlackFormat::mrkdwn(Str::limit($text, 600))."\n\n<{$link}|Read the full answer>";
    }

    /** Name the mark that a thread is in Slack's Agents panel; Slack doesn't say so on its messages. */
    private function panelKey(ChannelAccount $account, string $channel, string $thread): string
    {
        return "slack-panel:{$account->id}:{$channel}:{$thread}";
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
        return $this->accepted($method, fn (): Response => Http::withToken($token)->timeout(15)->asJson()->post(self::API.$method, $parameters));
    }

    /**
     * Call a Web API method that reads, refusing what it didn't accept; Slack ignores a JSON body on these.
     *
     * @param  array<string, string|int>  $parameters
     */
    private function read(string $token, string $method, array $parameters): Response
    {
        return $this->accepted($method, fn (): Response => Http::withToken($token)->timeout(15)->get(self::API.$method, $parameters));
    }

    /**
     * Get the answer to a call, refusing one that failed: Slack answers 200 and says so in the body.
     *
     * @param  Closure(): Response  $call
     */
    private function accepted(string $method, Closure $call): Response
    {
        try {
            $response = $call();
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
        $response = $this->read($account->credential('bot_token') ?? '', 'conversations.list', ['types' => 'public_channel,private_channel', 'exclude_archived' => 'true', 'limit' => 500]);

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
