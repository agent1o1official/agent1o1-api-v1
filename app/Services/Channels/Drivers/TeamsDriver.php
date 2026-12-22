<?php

declare(strict_types=1);

namespace App\Services\Channels\Drivers;

use App\Contracts\Channels\ChannelDriver;
use App\Contracts\Channels\DownloadsFiles;
use App\Contracts\Channels\EditsMessages;
use App\Contracts\Channels\IdentifiesMembers;
use App\Contracts\Channels\RoutesByPayload;
use App\Contracts\Channels\ShowsActivity;
use App\Data\Channels\Button;
use App\Data\Channels\ChannelCapabilities;
use App\Data\Channels\ChannelFile;
use App\Data\Channels\ConnectedAccount;
use App\Data\Channels\InboundMessage;
use App\Data\Channels\OutgoingMessage;
use App\Enums\Channels\ChannelKind;
use App\Exceptions\Channels\ChannelConnectFailed;
use App\Exceptions\Channels\InvalidChannelSignature;
use App\Models\Auth\User;
use App\Models\Channels\ChannelAccount;
use App\Models\Channels\ChannelConversation;
use App\Services\Http\SafeHttp;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Microsoft Teams through the platform's Azure bot: every activity arrives at one URL with a Bot Framework token, checked against Microsoft's signing keys, and names its organisation (tenant).
 *
 * A workspace claims an organisation when a member sends the bot
 * `connect CODE` with a code from the app, which the bot explains to an
 * organisation nobody claimed yet; replies go through the Bot
 * Connector API, with buttons on a card.
 */
final class TeamsDriver implements ChannelDriver, DownloadsFiles, EditsMessages, IdentifiesMembers, RoutesByPayload, ShowsActivity
{
    public const int CODE_MINUTES = 30;

    private const string OPENID_CONFIG = 'https://login.botframework.com/v1/.well-known/openidconfiguration';

    private const string ISSUER = 'https://api.botframework.com';

    private const int LEEWAY_SECONDS = 300;

    private const string HOW_TO_CONNECT = 'get a code in the app, in Settings → Channels, then send "connect CODE" here.';

    /** Get the service it talks to. */
    public function kind(): ChannelKind
    {
        return ChannelKind::Teams;
    }

    /**
     * Teams is connected from inside Teams, not with credentials.
     *
     * @return array<string, list<mixed>>
     */
    public function credentialRules(): array
    {
        return [];
    }

    /** Refuse: Teams is connected with a code sent to the bot. */
    public function connect(ChannelAccount $account, string $webhookUrl): ConnectedAccount
    {
        throw new ChannelConnectFailed('Connect Teams by sending the bot the code from Settings → Channels → Teams.');
    }

    /** Nothing to undo: the bot simply stops answering the organisation. */
    public function disconnect(ChannelAccount $account): void {}

    /** Teams makes no verification call on an account URL. */
    public function handshake(Request $request, ChannelAccount $account): ?Response
    {
        return null;
    }

    /** Refuse an activity without a valid Bot Framework token; there is nothing else to answer. */
    public function platformHandshake(Request $request): ?Response
    {
        if (! $this->tokenIsValid(Cast::string($request->header('Authorization')), Cast::string($request->input('serviceUrl')))) {
            throw new InvalidChannelSignature;
        }

        return null;
    }

    /** Find the organisation's account, or claim one with a connect code. */
    public function accountFor(Request $request): ?ChannelAccount
    {
        $tenant = Cast::string(Cast::array(Cast::array($request->input('channelData', []))['tenant'] ?? [])['id'] ?? Cast::array($request->input('conversation', []))['tenantId'] ?? null);

        if ($tenant === '') {
            return null;
        }

        $account = ChannelAccount::query()->where('kind', ChannelKind::Teams)->where('external_id', $tenant)->first();

        if ($account instanceof ChannelAccount) {
            return $account;
        }

        if ($this->isGreeting($request)) {
            $this->answer($request, 'Hi! To connect this organisation, '.self::HOW_TO_CONNECT);

            return null;
        }

        if ($request->input('type') !== 'message') {
            return null;
        }

        if (preg_match('/\bconnect\s+([A-Z0-9]{8})\b/i', $this->text($request), $match) !== 1) {
            $this->answer($request, 'This Microsoft 365 organisation isn\'t connected yet. To connect it, '.self::HOW_TO_CONNECT);
        } elseif (! $this->claim($request, $tenant, Str::upper($match[1]))) {
            $this->answer($request, 'That code has expired or was already used. Get a new one in the app, in Settings → Channels.');
        }

        return null;
    }

    /**
     * Read a message or a card button press.
     *
     * @return list<InboundMessage>
     */
    public function parse(Request $request, ChannelAccount $account): array
    {
        if ($this->isGreeting($request)) {
            $this->answer($request, 'Hi! Mention me with a question and I\'ll answer in the thread. Send !help to see what else you can do.');
        }

        if ($request->input('type') !== 'message') {
            return [];
        }

        $from = Cast::array($request->input('from', []));
        $conversation = Cast::array($request->input('conversation', []));
        $value = Cast::array($request->input('value', []));
        $button = isset($value['button_id']) ? Cast::string($value['button_id']) : null;
        $text = $this->text($request);
        $files = $this->filesOf($request);

        if ($text === '' && $button === null && $files === []) {
            return [];
        }

        $account->settings = [...$account->settings ?? [], 'service_url' => Cast::string($request->input('serviceUrl'))];
        $account->save();

        return [new InboundMessage(
            eventId: Cast::string($request->input('id')),
            externalUserId: Cast::string($from['aadObjectId'] ?? $from['id'] ?? null),
            threadKey: Cast::string($conversation['id'] ?? null),
            text: $text,
            displayName: Cast::string($from['name'] ?? null) ?: null,
            buttonId: $button,
            externalMessageId: Cast::string($request->input('id')),
            context: ['service_url' => Cast::string($request->input('serviceUrl')), 'conversation_id' => Cast::string($conversation['id'] ?? null)],
            files: $files,
        )];
    }

    /** Send an activity, with buttons on a hero card. */
    public function send(ChannelConversation $conversation, OutgoingMessage $message): string
    {
        $context = $conversation->context ?? [];
        $activity = ['type' => 'message', 'text' => mb_substr($message->text, 0, 28000)];

        if ($message->buttons !== []) {
            $activity['attachments'] = [['contentType' => 'application/vnd.microsoft.card.hero', 'content' => ['buttons' => array_map(fn (Button $button): array => ['type' => 'messageBack', 'title' => mb_substr($button->label, 0, 40), 'text' => $button->label, 'value' => ['button_id' => $button->id]], array_slice($message->buttons, 0, 6))]]];
        }

        return $this->activity(Cast::string($context['service_url'] ?? null), Cast::string($context['conversation_id'] ?? null), $activity);
    }

    /** Show typing while the reply is written. */
    public function showPickedUp(ChannelConversation $conversation, InboundMessage $inbound): void
    {
        $context = $conversation->context ?? [];
        $this->activity(Cast::string($context['service_url'] ?? null), Cast::string($context['conversation_id'] ?? null), ['type' => 'typing']);
    }

    /** Find the workspace member who sent a message, by the email Teams holds for them in the conversation. */
    public function memberOf(ChannelAccount $account, InboundMessage $inbound): ?User
    {
        $serviceUrl = Cast::string($inbound->context['service_url'] ?? null);
        $conversationId = Cast::string($inbound->context['conversation_id'] ?? null);

        if ($serviceUrl === '' || $conversationId === '' || $inbound->externalUserId === '') {
            return null;
        }

        try {
            $response = Http::withToken($this->botToken())->timeout(10)->get(rtrim($serviceUrl, '/').'/v3/conversations/'.rawurlencode($conversationId).'/members/'.rawurlencode($inbound->externalUserId));
        } catch (ConnectionException) {
            return null;
        }

        $email = Str::lower(Cast::string($response->json('email') ?? $response->json('userPrincipalName')));
        $user = ! $response->successful() || $email === '' ? null : User::query()->where('email', $email)->whereNotNull('email_verified_at')->first();

        return $user instanceof User && $account->workspace->isMember($user) ? $user : null;
    }

    /** Change a message's text. */
    public function edit(ChannelConversation $conversation, string $messageId, string $text): void
    {
        $context = $conversation->context ?? [];
        $response = Http::withToken($this->botToken())->timeout(15)->asJson()
            ->put(rtrim(Cast::string($context['service_url'] ?? null), '/').'/v3/conversations/'.rawurlencode(Cast::string($context['conversation_id'] ?? null)).'/activities/'.rawurlencode($messageId), ['type' => 'message', 'id' => $messageId, 'text' => mb_substr($text, 0, 28000)]);

        if ($response->failed()) {
            throw new RuntimeException("Teams refused the change (HTTP {$response->status()}).");
        }
    }

    /** Get what Teams can show. */
    public function capabilities(): ChannelCapabilities
    {
        return new ChannelCapabilities(buttons: true, maxTextLength: 28000, maxButtons: 6);
    }

    /** Get the cache key a connect code is kept under. */
    public static function codeKey(string $code): string
    {
        return 'channels:teams-connect:'.Str::upper($code);
    }

    /** Claim an organisation for the workspace that issued the code, and tell the person in Teams; false for a code that doesn't work. */
    private function claim(Request $request, string $tenant, string $code): bool
    {
        $issued = Cache::pull(self::codeKey($code));

        if (! is_array($issued)) {
            return false;
        }

        $account = ChannelAccount::query()->create([
            'workspace_id' => Cast::string($issued['workspace_id'] ?? null),
            'kind' => ChannelKind::Teams,
            'name' => 'Microsoft Teams',
            'external_id' => $tenant,
            'webhook_secret' => Str::random(64),
            'settings' => ['service_url' => Cast::string($request->input('serviceUrl'))],
            'created_by' => Cast::string($issued['user_id'] ?? null),
        ]);

        $this->answer($request, "This Teams organisation is now connected to {$account->workspace->name}.");

        return true;
    }

    /** Determine whether the activity is the bot itself being added to a chat or team. */
    private function isGreeting(Request $request): bool
    {
        $bot = Cast::string(Cast::array($request->input('recipient', []))['id'] ?? null);

        return $request->input('type') === 'conversationUpdate' && $bot !== '' && array_any(Cast::rows($request->input('membersAdded', [])), fn (array $member): bool => ($member['id'] ?? null) === $bot);
    }

    /** Answer where an activity came from; best effort. */
    private function answer(Request $request, string $text): void
    {
        try {
            $this->activity(Cast::string($request->input('serviceUrl')), Cast::string(Cast::array($request->input('conversation', []))['id'] ?? null), ['type' => 'message', 'text' => $text]);
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /** Fetch a file someone sent: one from OneDrive opens by itself, a pasted image needs the bot's token, which only goes to Microsoft's bot service. */
    public function download(ChannelAccount $account, ChannelFile $file): string
    {
        $host = Cast::string(parse_url($file->ref, PHP_URL_HOST));
        $fromBotService = parse_url($file->ref, PHP_URL_SCHEME) === 'https' && preg_match('/(^|\.)(smba\.trafficmanager\.net|botframework\.com)$/', $host) === 1;
        $response = $fromBotService ? Http::withToken($this->botToken())->withoutRedirecting()->timeout(30)->get($file->ref) : resolve(SafeHttp::class)->get($file->ref, timeoutSeconds: 30);

        return $response->successful() ? $response->body() : throw new RuntimeException("Teams wouldn't give the file: HTTP {$response->status()}.");
    }

    /**
     * Get the files on a message: shared files and pasted images, not cards.
     *
     * @return list<ChannelFile>
     */
    private function filesOf(Request $request): array
    {
        $files = [];

        foreach (Cast::rows($request->input('attachments', [])) as $attachment) {
            $type = Cast::string($attachment['contentType'] ?? null);
            $url = $type === 'application/vnd.microsoft.teams.file.download.info' ? Cast::string(Cast::array($attachment['content'] ?? [])['downloadUrl'] ?? null) : (str_starts_with($type, 'image/') ? Cast::string($attachment['contentUrl'] ?? null) : '');

            if ($url !== '') {
                $files[] = new ChannelFile($url, Cast::string($attachment['name'] ?? (str_starts_with($type, 'image/') ? 'image.png' : 'file')), $type);
            }
        }

        return $files;
    }

    /** Get the message text without the bot's own mention. */
    private function text(Request $request): string
    {
        return trim((string) preg_replace('#<at>.*?</at>#s', '', Cast::string($request->input('text'))));
    }

    /**
     * Post an activity to a conversation through the Bot Connector.
     *
     * @param  array<string, mixed>  $activity
     */
    private function activity(string $serviceUrl, string $conversationId, array $activity): string
    {
        $response = Http::withToken($this->botToken())->timeout(15)->asJson()->post(rtrim($serviceUrl, '/').'/v3/conversations/'.rawurlencode($conversationId).'/activities', $activity);

        if ($response->failed()) {
            throw new RuntimeException("Teams refused the message (HTTP {$response->status()}).");
        }

        return Cast::string($response->json('id'));
    }

    /** Get the bot's own token, cached until shortly before it expires. */
    private function botToken(): string
    {
        $cached = Cache::get('channels:teams:bot-token');

        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $response = Http::asForm()->timeout(15)->post('https://login.microsoftonline.com/'.Cast::string(config('channels.teams.token_tenant')).'/oauth2/v2.0/token', [
            'grant_type' => 'client_credentials',
            'client_id' => config('channels.teams.app_id'),
            'client_secret' => config('channels.teams.app_password'),
            'scope' => 'https://api.botframework.com/.default',
        ]);
        $token = Cast::string($response->json('access_token'));

        if ($token === '') {
            throw new RuntimeException('Microsoft refused the bot credentials.');
        }

        Cache::put('channels:teams:bot-token', $token, now()->addSeconds(max(60, Cast::int($response->json('expires_in') ?? 3600) - 300)));

        return $token;
    }

    /** Check a Bot Framework token: signed by Microsoft's key, for this bot, current, and for the activity's service. */
    private function tokenIsValid(string $authorization, string $serviceUrl): bool
    {
        $appId = Cast::string(config('channels.teams.app_id'));
        $parts = str_starts_with($authorization, 'Bearer ') ? explode('.', substr($authorization, 7)) : [];

        if ($appId === '' || count($parts) !== 3) {
            return false;
        }

        $header = json_decode((string) $this->base64UrlDecode($parts[0]), true);
        $claims = json_decode((string) $this->base64UrlDecode($parts[1]), true);
        $signature = $this->base64UrlDecode($parts[2]);

        if (! is_array($header) || ! is_array($claims) || ($header['alg'] ?? null) !== 'RS256' || $signature === null) {
            return false;
        }

        $certificate = $this->certificate(Cast::string($header['kid'] ?? null));
        $now = time();

        return $certificate !== null
            && openssl_verify("{$parts[0]}.{$parts[1]}", $signature, $certificate, OPENSSL_ALGO_SHA256) === 1
            && ($claims['iss'] ?? null) === self::ISSUER
            && ($claims['aud'] ?? null) === $appId
            && Cast::int($claims['exp'] ?? 0) + self::LEEWAY_SECONDS >= $now
            && Cast::int($claims['nbf'] ?? 0) - self::LEEWAY_SECONDS <= $now
            && (! isset($claims['serviceurl']) || rtrim(Cast::string($claims['serviceurl']), '/') === rtrim($serviceUrl, '/'));
    }

    /** Get Microsoft's signing certificate for a key id; an unknown id refetches the keys at most every five minutes. */
    private function certificate(string $kid): ?string
    {
        $keys = Cache::get('channels:teams:keys');

        if ((! is_array($keys) || ! isset($keys[$kid])) && Cache::add('channels:teams:keys-cooldown', true, 300)) {
            try {
                $jwks = Cast::string(Http::timeout(10)->get(self::OPENID_CONFIG)->json('jwks_uri'));
                $keys = [];

                foreach (Cast::rows($jwks === '' ? [] : Http::timeout(10)->get($jwks)->json('keys', [])) as $key) {
                    $x5c = Cast::strings($key['x5c'] ?? []);

                    if (isset($key['kid']) && $x5c !== []) {
                        $keys[Cast::string($key['kid'])] = $x5c[0];
                    }
                }

                Cache::put('channels:teams:keys', $keys, now()->addDay());
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        $x5c = is_array($keys) ? ($keys[$kid] ?? null) : null;

        return is_string($x5c) ? "-----BEGIN CERTIFICATE-----\n".chunk_split($x5c, 64, "\n").'-----END CERTIFICATE-----' : null;
    }

    /** Decode a base64url part of a token. */
    private function base64UrlDecode(string $value): ?string
    {
        $decoded = base64_decode(strtr($value, '-_', '+/').str_repeat('=', (4 - strlen($value) % 4) % 4), true);

        return $decoded === false ? null : $decoded;
    }
}
