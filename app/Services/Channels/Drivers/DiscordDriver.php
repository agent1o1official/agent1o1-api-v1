<?php

declare(strict_types=1);

namespace App\Services\Channels\Drivers;

use App\Contracts\Channels\AcknowledgesEvents;
use App\Contracts\Channels\ChannelDriver;
use App\Contracts\Channels\DownloadsFiles;
use App\Contracts\Channels\EditsMessages;
use App\Contracts\Channels\PostsToPlaces;
use App\Contracts\Channels\RoutesByPayload;
use App\Contracts\Channels\SuggestsNames;
use App\Data\Channels\Button;
use App\Data\Channels\ChannelCapabilities;
use App\Data\Channels\ChannelFile;
use App\Data\Channels\ConnectedAccount;
use App\Data\Channels\InboundMessage;
use App\Data\Channels\OutgoingMessage;
use App\Enums\Channels\ChannelKind;
use App\Exceptions\Channels\ChannelConnectFailed;
use App\Exceptions\Channels\InvalidChannelSignature;
use App\Models\Channels\ChannelAccount;
use App\Models\Channels\ChannelConversation;
use App\Services\Channels\ChannelDestinations;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use SodiumException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Discord through the platform's app: installed in a server by OAuth with `/ask` and `/agents` commands, its interactions arriving at one URL signed with Ed25519 and naming their server; replies go to the channel as the bot, with buttons.
 *
 * `/agents` and the `agent` option of `/ask` become the words agents understand in a channel ("agents", "use Sales bot", "clear", "ask Sales bot: ..."), so who may switch is decided in one place.
 */
final class DiscordDriver implements AcknowledgesEvents, ChannelDriver, DownloadsFiles, EditsMessages, PostsToPlaces, RoutesByPayload
{
    public const string COMMAND = 'ask';

    public const string AGENTS_COMMAND = 'agents';

    private const string API = 'https://discord.com/api/v10/';

    private const int PING = 1;

    private const int COMMAND_INTERACTION = 2;

    private const int COMPONENT_INTERACTION = 3;

    private const int AUTOCOMPLETE_INTERACTION = 4;

    /** Get the service it talks to. */
    public function kind(): ChannelKind
    {
        return ChannelKind::Discord;
    }

    /**
     * Discord is installed by OAuth, not with credentials.
     *
     * @return array<string, list<mixed>>
     */
    public function credentialRules(): array
    {
        return [];
    }

    /** Refuse: Discord is installed from the app's install link. */
    public function connect(ChannelAccount $account, string $webhookUrl): ConnectedAccount
    {
        throw new ChannelConnectFailed('Install Discord from Settings → Channels → Discord.');
    }

    /** Remove the bot from the server; best effort. */
    public function disconnect(ChannelAccount $account): void
    {
        Http::withHeaders(['Authorization' => 'Bot '.Cast::string(config('channels.discord.bot_token'))])->delete(self::API.'users/@me/guilds/'.$account->external_id);
    }

    /** Discord makes no verification call on an account URL. */
    public function handshake(Request $request, ChannelAccount $account): ?Response
    {
        return null;
    }

    /** Refuse an unsigned interaction, and answer Discord's ping. */
    public function platformHandshake(Request $request): ?Response
    {
        $key = Cast::string(config('channels.discord.public_key'));
        $signature = Cast::string($request->header('X-Signature-Ed25519'));
        $timestamp = Cast::string($request->header('X-Signature-Timestamp'));

        $signatureBytes = ctype_xdigit($signature) && strlen($signature) === 128 ? (string) hex2bin($signature) : '';
        $keyBytes = ctype_xdigit($key) && strlen($key) === 64 ? (string) hex2bin($key) : '';

        try {
            $valid = $signatureBytes !== '' && $keyBytes !== '' && sodium_crypto_sign_verify_detached($signatureBytes, $timestamp.$request->getContent(), $keyBytes);
        } catch (SodiumException) {
            $valid = false;
        }

        if (! $valid) {
            throw new InvalidChannelSignature;
        }

        return Cast::int($request->input('type')) === self::PING ? new JsonResponse(['type' => self::PING]) : null;
    }

    /** Find the server's account. */
    public function accountFor(Request $request): ?ChannelAccount
    {
        $guild = Cast::string($request->input('guild_id'));

        return $guild === '' ? null : ChannelAccount::query()->where('kind', ChannelKind::Discord)->where('external_id', $guild)->first();
    }

    /**
     * Read an `/ask` or `/agents` command or a button press.
     *
     * @return list<InboundMessage>
     */
    public function parse(Request $request, ChannelAccount $account): array
    {
        $type = Cast::int($request->input('type'));
        $data = Cast::array($request->input('data', []));
        $user = Cast::array(Cast::array($request->input('member', []))['user'] ?? $request->input('user', []));
        $channel = Cast::string($request->input('channel_id'));

        $options = array_column(Cast::rows($data['options'] ?? []), 'value', 'name');
        $file = Cast::array(Cast::array(Cast::array($data['resolved'] ?? [])['attachments'] ?? [])[Cast::string($options['file'] ?? null)] ?? []);

        [$text, $button] = match (true) {
            $type === self::COMMAND_INTERACTION && ($data['name'] ?? null) === self::COMMAND => [$this->askText($options), null],
            $type === self::COMMAND_INTERACTION && ($data['name'] ?? null) === self::AGENTS_COMMAND => [$this->agentsText($data), null],
            $type === self::COMPONENT_INTERACTION => ['', Cast::string($data['custom_id'] ?? null)],
            default => ['', null],
        };

        if ($text === '' && $button === null) {
            return [];
        }

        return [new InboundMessage(
            eventId: Cast::string($request->input('id')),
            externalUserId: Cast::string($user['id'] ?? null),
            threadKey: $channel,
            text: $text,
            displayName: Cast::string($user['global_name'] ?? $user['username'] ?? null) ?: null,
            buttonId: $button,
            context: ['channel_id' => $channel],
            files: isset($file['url']) ? [new ChannelFile(Cast::string($file['url']), Cast::string($file['filename'] ?? 'file'), isset($file['content_type']) ? Cast::string($file['content_type']) : null, isset($file['size']) ? Cast::int($file['size']) : null)] : [],
        )];
    }

    /**
     * Get what an `/ask` says: the question, put to the named agent when one was picked.
     *
     * @param  array<array-key, mixed>  $options
     */
    private function askText(array $options): string
    {
        $question = trim(Cast::string($options['question'] ?? null));
        $agent = trim(Cast::string($options['agent'] ?? null));

        return $question !== '' && $agent !== '' ? "ask {$agent}: {$question}" : $question;
    }

    /**
     * Get what an `/agents` subcommand says: "agents" to list them, "use <name>" to switch, or "clear".
     *
     * @param  array<array-key, mixed>  $data
     */
    private function agentsText(array $data): string
    {
        [$subcommand, $agent] = $this->agentsCommand($data);

        return match ($subcommand) {
            'use' => $agent === '' ? '' : "use {$agent}",
            'clear' => 'clear',
            'list' => 'agents',
            default => '',
        };
    }

    /**
     * Read an `/agents` subcommand and the agent it names.
     *
     * @param  array<array-key, mixed>  $data
     *
     * @return array{0: string, 1: string}
     */
    private function agentsCommand(array $data): array
    {
        $subcommand = Cast::array(Cast::rows($data['options'] ?? [])[0] ?? []);

        return [Cast::string($subcommand['name'] ?? null), trim(Cast::string(array_column(Cast::rows($subcommand['options'] ?? []), 'value', 'name')['agent'] ?? null))];
    }

    /** Fetch a file attached to the command. */
    public function download(ChannelAccount $account, ChannelFile $file): string
    {
        if (parse_url($file->ref, PHP_URL_SCHEME) !== 'https' || ! in_array(parse_url($file->ref, PHP_URL_HOST), ['cdn.discordapp.com', 'media.discordapp.net'], true)) {
            throw new RuntimeException('That file isn\'t kept by Discord.');
        }

        $response = Http::withoutRedirecting()->timeout(30)->get($file->ref);

        return $response->successful() ? $response->body() : throw new RuntimeException("Discord wouldn't give the file: HTTP {$response->status()}.");
    }

    /** Answer the interaction: suggest agents while a name is typed, show the question for a command, quietly accept a button press. */
    public function acknowledge(Request $request, array $messages): JsonResponse
    {
        $type = Cast::int($request->input('type'));

        if ($type === self::AUTOCOMPLETE_INTERACTION) {
            return new JsonResponse(['type' => 8, 'data' => ['choices' => array_map(fn (string $name): array => ['name' => mb_substr($name, 0, 100), 'value' => mb_substr($name, 0, 100)], $this->suggestions($request))]]);
        }

        if ($type === self::COMPONENT_INTERACTION) {
            return new JsonResponse(['type' => 6]);
        }

        $data = Cast::array($request->input('data', []));

        if (($data['name'] ?? null) === self::AGENTS_COMMAND) {
            return new JsonResponse(['type' => 4, 'data' => ['content' => '> /'.self::AGENTS_COMMAND.' '.trim(implode(' ', $this->agentsCommand($data)))]]);
        }

        $question = trim(Cast::string(array_column(Cast::rows($data['options'] ?? []), 'value', 'name')['question'] ?? null));

        return new JsonResponse(['type' => 4, 'data' => ['content' => $question === '' ? 'Ask me something with /ask.' : '> '.mb_substr($question, 0, 1900)]]);
    }

    /**
     * Get the agent names to offer for what is being typed, from wherever the server's messages go.
     *
     * @return list<string>
     */
    private function suggestions(Request $request): array
    {
        $account = $this->accountFor($request);
        $destination = $account instanceof ChannelAccount ? resolve(ChannelDestinations::class)->find($account->destination) : null;

        return $account instanceof ChannelAccount && $destination instanceof SuggestsNames ? $destination->suggestNames($account, $this->typed(Cast::rows(Cast::array($request->input('data', []))['options'] ?? []))) : [];
    }

    /**
     * Find what is being typed into the focused option, however deep in a subcommand it is.
     *
     * @param  list<array<array-key, mixed>>  $options
     */
    private function typed(array $options): string
    {
        foreach ($options as $option) {
            if (($option['focused'] ?? false) === true) {
                return Cast::string($option['value'] ?? null);
            }

            $nested = $this->typed(Cast::rows($option['options'] ?? []));

            if ($nested !== '') {
                return $nested;
            }
        }

        return '';
    }

    /** Post a message to the channel as the bot, with buttons. */
    public function send(ChannelConversation $conversation, OutgoingMessage $message): string
    {
        $components = $message->buttons === [] ? null : [['type' => 1, 'components' => array_map(fn (Button $button): array => ['type' => 2, 'style' => 1, 'label' => mb_substr($button->label, 0, 80), 'custom_id' => substr($button->id, 0, 100)], array_slice($message->buttons, 0, 5))]];

        $response = Http::withHeaders(['Authorization' => 'Bot '.Cast::string(config('channels.discord.bot_token'))])->timeout(15)->asJson()
            ->post(self::API.'channels/'.Cast::string(($conversation->context ?? [])['channel_id'] ?? null).'/messages', array_filter(['content' => mb_substr($message->text, 0, 2000), 'components' => $components, 'allowed_mentions' => ['parse' => []]], fn (mixed $value): bool => $value !== null));

        if ($response->failed()) {
            throw new RuntimeException("Discord refused the message (HTTP {$response->status()}).");
        }

        return Cast::string($response->json('id'));
    }

    /** Change a message's text. */
    public function edit(ChannelConversation $conversation, string $messageId, string $text): void
    {
        $response = Http::withHeaders(['Authorization' => 'Bot '.Cast::string(config('channels.discord.bot_token'))])->timeout(15)->asJson()
            ->patch(self::API.'channels/'.Cast::string(($conversation->context ?? [])['channel_id'] ?? null)."/messages/{$messageId}", ['content' => mb_substr($text, 0, 2000), 'allowed_mentions' => ['parse' => []]]);

        if ($response->failed()) {
            throw new RuntimeException("Discord refused the change (HTTP {$response->status()}).");
        }
    }

    /** Get what Discord can show. */
    public function capabilities(): ChannelCapabilities
    {
        return new ChannelCapabilities(buttons: true, maxTextLength: 2000, maxButtons: 5);
    }

    /**
     * Exchange an install code for the server it installed into, and add the commands there.
     *
     * @return array{id: string, name: string}
     */
    public function install(string $code, string $redirectUri): array
    {
        $response = Http::asForm()->post(self::API.'oauth2/token', ['client_id' => config('channels.discord.application_id'), 'client_secret' => config('channels.discord.client_secret'), 'grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => $redirectUri]);
        $guild = ['id' => Cast::string($response->json('guild.id')), 'name' => Cast::string($response->json('guild.name'))];

        if ($response->failed() || $guild['id'] === '') {
            throw new ChannelConnectFailed('Discord refused the install.');
        }

        $this->registerCommands($guild['id']);

        return $guild;
    }

    /** Set the server's commands to `/ask` and `/agents`, replacing whatever it had; get whether Discord took them. */
    public function registerCommands(string $guildId): bool
    {
        $agent = ['type' => 3, 'name' => 'agent', 'description' => 'Which agent', 'autocomplete' => true];

        return Http::withHeaders(['Authorization' => 'Bot '.Cast::string(config('channels.discord.bot_token'))])->timeout(15)->asJson()
            ->put(self::API.'applications/'.Cast::string(config('channels.discord.application_id'))."/guilds/{$guildId}/commands", [
                [
                    'name' => self::COMMAND,
                    'description' => 'Ask the assistant',
                    'options' => [
                        ['type' => 3, 'name' => 'question', 'description' => 'What do you want to ask?', 'required' => true],
                        [...$agent, 'description' => 'Ask a specific agent instead of this channel\'s', 'required' => false],
                        ['type' => 11, 'name' => 'file', 'description' => 'A file to go with it', 'required' => false],
                    ],
                ],
                [
                    'name' => self::AGENTS_COMMAND,
                    'description' => 'Which agent answers in this channel',
                    'options' => [
                        ['type' => 1, 'name' => 'list', 'description' => 'The agents you can ask here'],
                        ['type' => 1, 'name' => 'use', 'description' => 'Set the agent that answers /ask in this channel', 'options' => [[...$agent, 'required' => true]]],
                        ['type' => 1, 'name' => 'clear', 'description' => 'Go back to the channel\'s usual agent'],
                    ],
                ],
            ])->successful();
    }

    /**
     * List the server's text channels.
     *
     * @return list<array{id: string, name: string, type: string, is_member: bool}>
     */
    public function places(ChannelAccount $account): array
    {
        $response = Http::withHeaders(['Authorization' => 'Bot '.Cast::string(config('channels.discord.bot_token'))])->timeout(15)->get(self::API."guilds/{$account->external_id}/channels");

        return array_values(array_map(fn (array $channel): array => ['id' => Cast::string($channel['id'] ?? null), 'name' => '#'.Cast::string($channel['name'] ?? null), 'type' => 'channel', 'is_member' => true], array_filter(Cast::rows($response->json()), fn (array $channel): bool => ($channel['type'] ?? null) === 0)));
    }

    /**
     * Start in a channel, where replies already arrive.
     *
     * @return array{thread_key: string, context: array<string, mixed>}
     */
    public function startAt(ChannelAccount $account, string $place): array
    {
        return ['thread_key' => $place, 'context' => ['channel_id' => $place]];
    }

    /**
     * Keep the channel as the thread.
     *
     * @return ?array{thread_key: string, context: array<string, mixed>}
     */
    public function afterFirstPost(ChannelConversation $conversation, string $postedId): ?array
    {
        return null;
    }
}
