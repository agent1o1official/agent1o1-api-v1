<?php

declare(strict_types=1);

namespace App\Services\Channels\Drivers;

use App\Contracts\Channels\ChannelDriver;
use App\Contracts\Channels\ChecksReplacedKeys;
use App\Contracts\Channels\DescribesAccount;
use App\Contracts\Channels\DownloadsFiles;
use App\Contracts\Channels\EditsMessages;
use App\Contracts\Channels\NamesAccountInKeys;
use App\Contracts\Channels\PostsToPlaces;
use App\Contracts\Channels\PresentsProfile;
use App\Contracts\Channels\SendsFiles;
use App\Contracts\Channels\ShowsActivity;
use App\Contracts\Channels\StartsAfresh;
use App\Data\Channels\AccountProfile;
use App\Data\Channels\Button;
use App\Data\Channels\ChannelCapabilities;
use App\Data\Channels\ChannelFile;
use App\Data\Channels\ConnectedAccount;
use App\Data\Channels\InboundMessage;
use App\Data\Channels\OutgoingFile;
use App\Data\Channels\OutgoingMessage;
use App\Enums\Channels\ChannelKind;
use App\Exceptions\Channels\ChannelConnectFailed;
use App\Exceptions\Channels\InvalidChannelSignature;
use App\Models\Channels\ChannelAccount;
use App\Models\Channels\ChannelConversation;
use App\Services\Channels\ChannelDestinations;
use App\Services\Channels\Telegram\TelegramFormat;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Throwable;

/**
 * Telegram bots: connected with a BotFather token, the webhook set to the account URL with its secret, messages and button presses read, replies sent with inline buttons.
 *
 * In a group the bot answers only a command or a message that names it, and
 * the group is one conversation (a forum topic its own); with answers_groups
 * off in the account's settings it stays quiet in groups altogether. The
 * groups and channels it is added to are kept, so an agent can post there.
 */
final class TelegramDriver implements ChannelDriver, ChecksReplacedKeys, DownloadsFiles, EditsMessages, NamesAccountInKeys, PostsToPlaces, PresentsProfile, SendsFiles, ShowsActivity
{
    private const string API = 'https://api.telegram.org/bot';

    private const int MAX_TEXT = 4096;

    private const array UPDATES = ['message', 'callback_query', 'my_chat_member'];

    /** The Bot API takes uploads up to 50 MB, and photos up to 10 MB. */
    private const int MAX_UPLOAD_BYTES = 50 * 1024 * 1024;

    private const int MAX_PHOTO_BYTES = 10 * 1024 * 1024;

    /** Get the service it talks to. */
    public function kind(): ChannelKind
    {
        return ChannelKind::Telegram;
    }

    /**
     * Get the validation rules for the credentials.
     *
     * @return array<string, list<mixed>>
     */
    public function credentialRules(): array
    {
        return ['token' => ['required', 'string', 'regex:/^\d+:[A-Za-z0-9_-]{30,}$/']];
    }

    /** Check the token and set the webhook. */
    public function connect(ChannelAccount $account, string $webhookUrl): ConnectedAccount
    {
        $token = $account->credential('token') ?? '';

        try {
            $bot = $this->call($token, 'getMe');
            $this->call($token, 'setWebhook', ['url' => $webhookUrl, 'secret_token' => $account->webhook_secret, 'allowed_updates' => self::UPDATES, 'drop_pending_updates' => true]);
        } catch (Throwable) {
            throw new ChannelConnectFailed('Telegram refused the bot token. Copy it again from BotFather.');
        }

        $this->present($account);
        $account->settings = [...$account->settings ?? [], 'username' => Cast::string($bot->json('result.username'))];

        return new ConnectedAccount(Cast::string($bot->json('result.id')), '@'.Cast::string($bot->json('result.username')));
    }

    /** Point the bot's webhook at the address given, keeping the updates waiting for it, as after the app moved to a new domain, and refresh its menu. */
    public function repoint(ChannelAccount $account, string $webhookUrl): void
    {
        $this->call($account->credential('token') ?? '', 'setWebhook', ['url' => $webhookUrl, 'secret_token' => $account->webhook_secret, 'allowed_updates' => self::UPDATES, 'drop_pending_updates' => false]);
        $this->present($account);
    }

    /** Get the account the keys are for. */
    public function accountNamedInKeys(ChannelAccount $account): string
    {
        return Str::before($account->credential('token') ?? '', ':');
    }

    /**
     * Check the bot's new token by pointing its webhook here again, which keeps the updates waiting for it, unlike connecting.
     *
     * @throws ChannelConnectFailed
     */
    public function checkReplacedKeys(ChannelAccount $account, string $webhookUrl): ConnectedAccount
    {
        try {
            $this->repoint($account, $webhookUrl);
        } catch (Throwable) {
            throw new ChannelConnectFailed('Telegram refused the bot token. Copy it again from BotFather.');
        }

        return new ConnectedAccount($this->accountNamedInKeys($account));
    }

    /** Give the bot its command menu, and the description of what answers it, else the platform's; a bot that refuses keeps working without them. */
    public function present(ChannelAccount $account): void
    {
        $token = $account->credential('token') ?? '';
        $destination = resolve(ChannelDestinations::class)->find($account->destination);
        $profile = $destination instanceof DescribesAccount ? $destination->profile($account) : null;

        try {
            $this->call($token, 'setMyCommands', ['commands' => [
                ...($destination instanceof StartsAfresh ? [['command' => 'new', 'description' => 'Start a fresh conversation']] : []),
                ['command' => 'help', 'description' => 'What you can send'],
                ['command' => 'stop', 'description' => 'Stop the reply being written'],
                ['command' => 'link', 'description' => 'Link your account'],
            ]]);
            $this->call($token, 'setMyDescription', ['description' => Str::limit($this->description($profile), 512, '')]);
            $this->call($token, 'setMyShortDescription', ['short_description' => Str::limit($this->shortDescription($profile), 120, '')]);
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /** Get the text a new chat with the bot shows. */
    private function description(?AccountProfile $profile): string
    {
        if (! $profile instanceof AccountProfile) {
            return Cast::string(config('channels.telegram.description'));
        }

        $about = trim($profile->description ?? '');

        return ($about !== '' ? "{$profile->name}: {$about}" : "I'm {$profile->name}, an AI agent.")."\n\nAsk me anything: type, or send a voice message, a photo or a document.";
    }

    /** Get the line the bot's profile shows. */
    private function shortDescription(?AccountProfile $profile): string
    {
        if (! $profile instanceof AccountProfile) {
            return Cast::string(config('channels.telegram.short_description'));
        }

        $about = trim($profile->description ?? '');

        return $about !== '' ? $about : "{$profile->name}, an AI agent.";
    }

    /** Remove the webhook. */
    public function disconnect(ChannelAccount $account): void
    {
        $this->call($account->credential('token') ?? '', 'deleteWebhook');
    }

    /** Telegram makes no verification call. */
    public function handshake(Request $request, ChannelAccount $account): ?SymfonyResponse
    {
        return null;
    }

    /**
     * Read a message or button press, checking the secret Telegram sends back.
     *
     * @return list<InboundMessage>
     */
    public function parse(Request $request, ChannelAccount $account): array
    {
        if (! hash_equals($account->webhook_secret, Cast::string($request->header('X-Telegram-Bot-Api-Secret-Token')))) {
            throw new InvalidChannelSignature;
        }

        $update = $request->all();
        $updateId = Cast::string($update['update_id'] ?? null);

        if (is_array($update['callback_query'] ?? null)) {
            return $this->buttonPress($account, $updateId, $update['callback_query']);
        }

        if (is_array($update['my_chat_member'] ?? null)) {
            $this->rememberMembership($account, $update['my_chat_member']);

            return [];
        }

        $message = is_array($update['message'] ?? null) ? $update['message'] : null;
        $text = trim(Cast::string($message['text'] ?? $message['caption'] ?? null));
        $from = is_array($message['from'] ?? null) ? $message['from'] : [];
        $chat = is_array($message['chat'] ?? null) ? $message['chat'] : [];

        $files = $message === null ? [] : $this->filesOf($message);

        if ($message === null || ($text === '' && $files === []) || ($from['is_bot'] ?? false) === true) {
            return [];
        }

        $private = ($chat['type'] ?? null) === 'private';
        $username = Cast::string($account->settings['username'] ?? null);

        if (! $private && ($account->settings['answers_groups'] ?? true) === false) {
            return [];
        }

        $repliedTo = is_array($message['reply_to_message'] ?? null) ? $message['reply_to_message'] : [];
        $repliedToBot = $username !== '' && mb_strtolower(Cast::string(Cast::array($repliedTo['from'] ?? [])['username'] ?? null)) === mb_strtolower($username);

        if (! $private && ! $repliedToBot && ! str_starts_with($text, '/') && ($username === '' || ! str_contains(mb_strtolower($text), '@'.mb_strtolower($username)))) {
            return [];
        }

        $text = $username === '' ? $text : trim(str_ireplace('@'.$username, '', $text));
        $quoted = $repliedToBot ? null : $this->quoted($repliedTo);

        $chatId = Cast::string($chat['id'] ?? null);
        $topic = isset($message['message_thread_id']) ? Cast::string($message['message_thread_id']) : null;

        return [new InboundMessage(
            eventId: $updateId,
            externalUserId: Cast::string($from['id'] ?? null),
            threadKey: $topic === null ? $chatId : "{$chatId}:{$topic}",
            text: $quoted === null ? $text : trim("{$quoted}\n\n{$text}"),
            displayName: trim(Cast::string($from['first_name'] ?? null).' '.Cast::string($from['last_name'] ?? null)) ?: null,
            externalMessageId: Cast::string($message['message_id'] ?? null),
            context: array_filter(['chat_id' => $chatId, 'topic_id' => $topic, 'private' => $private, 'title' => $private ? null : Cast::string($chat['title'] ?? null)], fn (mixed $value): bool => $value !== null && $value !== ''),
            files: $files,
        )];
    }

    /**
     * Get the message someone replied to when they asked, when it wasn't the bot's own: bots can't read a chat's history, but Telegram sends the message a reply answers.
     *
     * @param  array<mixed>  $repliedTo
     */
    private function quoted(array $repliedTo): ?string
    {
        $text = trim(Cast::string($repliedTo['text'] ?? $repliedTo['caption'] ?? null));

        // A forum's messages "reply" to the topic's first message.
        if ($text === '' || isset($repliedTo['forum_topic_created'])) {
            return null;
        }

        $from = Cast::array($repliedTo['from'] ?? []);
        $author = trim(Cast::string($from['first_name'] ?? null).' '.Cast::string($from['last_name'] ?? null)) ?: (Cast::string($from['username'] ?? null) ?: 'Someone');

        return "(Replying to {$author}: \"".Str::limit($text, 2000).'")';
    }

    /** Fetch a file someone sent the bot. */
    public function download(ChannelAccount $account, ChannelFile $file): string
    {
        $token = $account->credential('token') ?? '';
        $path = Cast::string($this->call($token, 'getFile', ['file_id' => $file->ref])->json('result.file_path'));

        try {
            $response = Http::timeout(30)->get("https://api.telegram.org/file/bot{$token}/{$path}");
        } catch (ConnectionException) {
            // The client's own message names the URL, and so the bot's token, which must not reach the logs.
            throw new RuntimeException("Telegram couldn't be reached (file).");
        }

        return $path !== '' && $response->successful() ? $response->body() : throw new RuntimeException("Telegram wouldn't give the file: HTTP {$response->status()}.");
    }

    /**
     * Get the files on a message: the largest size of a photo, a document, or a voice or audio message.
     *
     * @param  array<mixed>  $message
     *
     * @return list<ChannelFile>
     */
    private function filesOf(array $message): array
    {
        $photos = Cast::rows($message['photo'] ?? []);
        $found = array_filter([
            'photo.jpg' => $photos === [] ? [] : array_last($photos),
            'document' => Cast::array($message['document'] ?? []),
            'voice.ogg' => Cast::array($message['voice'] ?? []),
            'audio.mp3' => Cast::array($message['audio'] ?? []),
            'video.mp4' => Cast::array($message['video'] ?? $message['video_note'] ?? []),
        ], fn (array $file): bool => isset($file['file_id']));

        return array_map(fn (string $name, array $file): ChannelFile => new ChannelFile(Cast::string($file['file_id']), Cast::string($file['file_name'] ?? $name), isset($file['mime_type']) ? Cast::string($file['mime_type']) : null, isset($file['file_size']) ? Cast::int($file['file_size']) : null), array_keys($found), $found);
    }

    /** Send a message, with buttons as an inline keyboard. */
    public function send(ChannelConversation $conversation, OutgoingMessage $message): string
    {
        $context = $conversation->context ?? [];
        $keyboard = array_map(fn (Button $button): array => [['text' => mb_substr($button->label, 0, 60), 'callback_data' => substr($button->id, 0, 64)]], array_slice($message->buttons, 0, $this->capabilities()->maxButtons));

        $response = $this->formatted($conversation->account->credential('token') ?? '', 'sendMessage', mb_substr($message->text, 0, self::MAX_TEXT), array_filter([
            'chat_id' => Cast::string($context['chat_id'] ?? null),
            'message_thread_id' => isset($context['topic_id']) ? (int) Cast::string($context['topic_id']) : null,
            'link_preview_options' => ['is_disabled' => true],
            'reply_markup' => $keyboard === [] ? null : ['inline_keyboard' => $keyboard],
        ], fn (mixed $value): bool => $value !== null));

        return Cast::string($response->json('result.message_id'));
    }

    /** Show typing, and react with 👀 to the message that was picked up. */
    public function showPickedUp(ChannelConversation $conversation, InboundMessage $inbound): void
    {
        $token = $conversation->account->credential('token') ?? '';
        $chatId = Cast::string($conversation->context['chat_id'] ?? null);
        $topic = $conversation->context['topic_id'] ?? null;

        $this->call($token, 'sendChatAction', array_filter(['chat_id' => $chatId, 'action' => 'typing', 'message_thread_id' => $topic === null ? null : (int) Cast::string($topic)], fn (mixed $value): bool => $value !== null));

        if (($inbound->externalMessageId ?? '') !== '') {
            $this->call($token, 'setMessageReaction', ['chat_id' => $chatId, 'message_id' => (int) $inbound->externalMessageId, 'reaction' => [['type' => 'emoji', 'emoji' => '👀']]]);
        }
    }

    /** Determine whether the file fits the Bot API's upload limit. */
    public function canSendFile(int $bytes): bool
    {
        return $bytes > 0 && $bytes <= self::MAX_UPLOAD_BYTES;
    }

    /** Upload a file: an image Telegram shows inline as a photo, anything else as a document. */
    public function sendFile(ChannelConversation $conversation, OutgoingFile $file): string
    {
        $context = $conversation->context ?? [];
        $asPhoto = in_array($file->mimeType, ['image/jpeg', 'image/png', 'image/webp'], true) && strlen($file->contents) <= self::MAX_PHOTO_BYTES;
        $method = $asPhoto ? 'sendPhoto' : 'sendDocument';
        $fields = array_filter([
            'chat_id' => Cast::string($context['chat_id'] ?? null),
            'message_thread_id' => isset($context['topic_id']) ? Cast::string($context['topic_id']) : null,
        ], fn (?string $value): bool => $value !== null && $value !== '');

        try {
            $response = Http::timeout(60)->attach($asPhoto ? 'photo' : 'document', $file->contents, $file->filename)->post(self::API.($conversation->account->credential('token') ?? '').'/'.$method, $fields);
        } catch (ConnectionException) {
            throw new RuntimeException("Telegram couldn't be reached ({$method}).");
        }

        if ($response->json('ok') !== true) {
            throw new RuntimeException("Telegram refused {$method}: ".Cast::string($response->json('description') ?? "HTTP {$response->status()}"));
        }

        return Cast::string($response->json('result.message_id'));
    }

    /** Change a message's text. */
    public function edit(ChannelConversation $conversation, string $messageId, string $text): void
    {
        $this->formatted($conversation->account->credential('token') ?? '', 'editMessageText', mb_substr($text, 0, self::MAX_TEXT), ['chat_id' => Cast::string($conversation->context['chat_id'] ?? null), 'message_id' => (int) $messageId, 'link_preview_options' => ['is_disabled' => true]]);
    }

    /** Get what Telegram can show. */
    public function capabilities(): ChannelCapabilities
    {
        return new ChannelCapabilities(buttons: true, maxTextLength: self::MAX_TEXT, maxButtons: 8);
    }

    /**
     * Read a button press, answering it so Telegram stops its spinner.
     *
     * @param  array<mixed>  $callback
     *
     * @return list<InboundMessage>
     */
    private function buttonPress(ChannelAccount $account, string $updateId, array $callback): array
    {
        $from = is_array($callback['from'] ?? null) ? $callback['from'] : [];
        $message = is_array($callback['message'] ?? null) ? $callback['message'] : [];
        $chatId = Cast::string(is_array($message['chat'] ?? null) ? ($message['chat']['id'] ?? null) : null);
        $topic = isset($message['message_thread_id']) ? Cast::string($message['message_thread_id']) : null;

        try {
            $this->call($account->credential('token') ?? '', 'answerCallbackQuery', ['callback_query_id' => Cast::string($callback['id'] ?? null)]);
        } catch (Throwable $exception) {
            report($exception);
        }

        return [new InboundMessage(
            eventId: $updateId,
            externalUserId: Cast::string($from['id'] ?? null),
            threadKey: $topic === null ? $chatId : "{$chatId}:{$topic}",
            text: '',
            displayName: trim(Cast::string($from['first_name'] ?? null).' '.Cast::string($from['last_name'] ?? null)) ?: null,
            buttonId: Cast::string($callback['data'] ?? null),
            context: array_filter(['chat_id' => $chatId, 'topic_id' => $topic], fn (mixed $value): bool => $value !== null),
        )];
    }

    /**
     * Send the text's Markdown as Telegram HTML, or as written when Telegram can't read the HTML.
     *
     * @param  array<string, mixed>  $parameters
     */
    private function formatted(string $token, string $method, string $text, array $parameters): Response
    {
        try {
            return $this->call($token, $method, [...$parameters, 'text' => TelegramFormat::html($text), 'parse_mode' => 'HTML']);
        } catch (RuntimeException $exception) {
            if (! str_contains(mb_strtolower($exception->getMessage()), "can't parse entities")) {
                throw $exception;
            }

            return $this->call($token, $method, [...$parameters, 'text' => $text]);
        }
    }

    /**
     * Call the Bot API, refusing what it didn't accept.
     *
     * @param  array<string, mixed>  $parameters
     */
    private function call(string $token, string $method, array $parameters = []): Response
    {
        try {
            $response = Http::timeout(15)->asJson()->post(self::API.$token.'/'.$method, $parameters);
        } catch (ConnectionException) {
            throw new RuntimeException("Telegram couldn't be reached ({$method}).");
        }

        if ($response->json('ok') !== true) {
            throw new RuntimeException("Telegram refused {$method}: ".Cast::string($response->json('description') ?? "HTTP {$response->status()}"));
        }

        return $response;
    }

    /**
     * Keep the groups and channels the bot is in up to date when it is added to one or taken out.
     *
     * @param  array<mixed>  $change
     */
    private function rememberMembership(ChannelAccount $account, array $change): void
    {
        $chat = Cast::array($change['chat'] ?? []);
        $id = Cast::string($chat['id'] ?? null);
        $type = Cast::string($chat['type'] ?? null);

        if ($id === '' || ! in_array($type, ['group', 'supergroup', 'channel'], true)) {
            return;
        }

        $member = Cast::array($change['new_chat_member'] ?? []);
        $isMember = match (Cast::string($member['status'] ?? null)) {
            'member', 'administrator', 'creator' => true,
            'restricted' => ($member['is_member'] ?? false) === true,
            default => false,
        };

        DB::transaction(function () use ($account, $chat, $id, $type, $isMember): void {
            $locked = ChannelAccount::query()->lockForUpdate()->findOrFail($account->id);
            $locked->update(['settings' => [...$locked->settings ?? [], 'chats' => [...Cast::array($locked->settings['chats'] ?? []), "chat:{$id}" => [
                'id' => $id,
                'name' => Cast::string($chat['title'] ?? $chat['username'] ?? $id),
                'type' => $type === 'channel' ? 'channel' : 'group',
                'is_member' => $isMember,
            ]]]]);
        });
        Cache::forget("channel-places:{$account->id}");
    }

    /**
     * List the groups and channels the bot was added to or has heard from, without those it was taken out of; Telegram can't list the chats a bot is in.
     *
     * @return list<array{id: string, name: string, type: string, is_member: bool}>
     */
    public function places(ChannelAccount $account): array
    {
        $known = array_map(fn (array $chat): array => ['id' => Cast::string($chat['id'] ?? null), 'name' => Cast::string($chat['name'] ?? null), 'type' => Cast::string($chat['type'] ?? null), 'is_member' => ($chat['is_member'] ?? false) === true], Cast::rows($account->settings['chats'] ?? []));
        $heardFrom = array_values(ChannelConversation::query()->where('account_id', $account->id)->get(['thread_key', 'context'])
            ->filter(fn (ChannelConversation $conversation): bool => ($conversation->context['private'] ?? true) === false && ! isset($conversation->context['topic_id']))
            ->map(fn (ChannelConversation $conversation): array => ['id' => Cast::string($conversation->context['chat_id'] ?? $conversation->thread_key), 'name' => Cast::string($conversation->context['title'] ?? $conversation->context['chat_id'] ?? $conversation->thread_key), 'type' => 'group', 'is_member' => true])
            ->all());

        return array_values(collect([...$known, ...$heardFrom])->unique('id')->filter(fn (array $place): bool => $place['is_member'])->all());
    }

    /**
     * Start in a group, where replies already arrive.
     *
     * @return array{thread_key: string, context: array<string, mixed>}
     */
    public function startAt(ChannelAccount $account, string $place): array
    {
        return ['thread_key' => $place, 'context' => ['chat_id' => $place, 'private' => false]];
    }

    /**
     * Keep the group as the thread.
     *
     * @return ?array{thread_key: string, context: array<string, mixed>}
     */
    public function afterFirstPost(ChannelConversation $conversation, string $postedId): ?array
    {
        return null;
    }
}
