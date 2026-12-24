<?php

declare(strict_types=1);

use App\Data\Channels\Button;
use App\Data\Channels\OutgoingMessage;
use App\Models\Ai\ModelCatalog;
use App\Models\Channels\ChannelAccount;
use App\Models\Channels\ChannelConversation;
use App\Models\Workspaces\Workspace;
use App\Services\Channels\ChannelDestinations;
use App\Services\Channels\ChannelOutbox;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Laravel\Passport\Passport;
use Tests\Fakes\FakeChannelDestination;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Http::preventStrayRequests();
    $this->destination = new FakeChannelDestination;
    resolve(ChannelDestinations::class)->register($this->destination);
    $this->workspace = Workspace::factory()->create();
    $this->base = "/api/v1/workspaces/{$this->workspace->id}/channels";
    Passport::actingAs($this->workspace->owner);
});

/** Base64url-encode a token part. */
function b64url(string $value): string
{
    return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
}

it('connects a Teams organisation with a code, checks Bot Framework tokens, and replies with card buttons', function (): void {
    config()->set('channels.teams', ['app_id' => 'bot-app', 'app_password' => 'pw', 'token_tenant' => 'botframework.com']);
    $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    $certificate = openssl_csr_sign(openssl_csr_new(['commonName' => 'botframework'], $key), null, $key, 1);
    openssl_x509_export($certificate, $pem);
    $x5c = str_replace(['-----BEGIN CERTIFICATE-----', '-----END CERTIFICATE-----', "\n"], '', $pem);
    $serviceUrl = 'https://smba.trafficmanager.net/emea/';

    Http::fake([
        'login.botframework.com/v1/.well-known/keys' => Http::response(['keys' => [['kid' => 'k1', 'x5c' => [$x5c]]]]),
        'login.botframework.com/v1/.well-known/openidconfiguration' => Http::response(['jwks_uri' => 'https://login.botframework.com/v1/.well-known/keys']),
        'login.microsoftonline.com/*' => Http::response(['access_token' => 'bot-token', 'expires_in' => 3600]),
        'smba.trafficmanager.net/*' => Http::response(['id' => 'act-out']),
    ]);

    $token = function (array $claims = []) use ($key): string {
        $head = b64url(json_encode(['alg' => 'RS256', 'kid' => 'k1']));
        $body = b64url(json_encode([...['iss' => 'https://api.botframework.com', 'aud' => 'bot-app', 'exp' => time() + 600, 'nbf' => time() - 10], ...$claims]));
        openssl_sign("{$head}.{$body}", $signature, $key, OPENSSL_ALGO_SHA256);

        return "Bearer {$head}.{$body}.".b64url($signature);
    };
    $activity = fn (string $id, string $text, array $extra = []): array => ['type' => 'message', 'id' => $id, 'text' => $text, 'serviceUrl' => $serviceUrl, 'from' => ['id' => '29:u', 'aadObjectId' => 'aad-1', 'name' => 'Sam'], 'conversation' => ['id' => 'conv-1'], 'channelData' => ['tenant' => ['id' => 'tenant-1']], ...$extra];
    $url = route('hooks.channels.platform', ['kind' => 'teams']);
    $send = fn (array $body, string $auth): TestResponse => $this->postJson($url, $body, ['Authorization' => $auth]);

    $code = $this->postJson("{$this->base}/teams/connect-code")->assertOk()->json('data.code');

    $send($activity('a0', 'hi'), $token(['aud' => 'someone-else']))->assertUnauthorized();
    $said = fn (string $text): Closure => fn (HttpRequest $request): bool => str_contains($request->url(), 'conversations/conv-1/activities') && str_contains((string) ($request['text'] ?? ''), $text);
    $added = ['type' => 'conversationUpdate', 'recipient' => ['id' => '28:bot'], 'membersAdded' => [['id' => '28:bot']]];
    $send($activity('g0', '', $added), $token())->assertOk();
    Http::assertSent($said('Hi! To connect this organisation, get a code'));
    $send($activity('g1', '<at>Bot</at> hello?'), $token())->assertOk();
    Http::assertSent($said('isn\'t connected yet'));
    $send($activity('g2', 'connect ZZZZ9999'), $token())->assertOk();
    Http::assertSent($said('That code has expired'));
    expect(ChannelAccount::query()->exists())->toBeFalse();

    $send($activity('a1', "<at>Bot</at> connect {$code}"), $token())->assertOk();

    $account = ChannelAccount::query()->sole();
    $account->update(['destination' => 'fake_destination']);
    expect($account->external_id)->toBe('tenant-1')->and($account->workspace_id)->toBe($this->workspace->id);
    Http::assertSent(fn (HttpRequest $request): bool => str_contains($request->url(), 'conversations/conv-1/activities') && str_contains($request['text'], 'now connected'));

    $send($activity('g3', '', $added), $token())->assertOk();
    Http::assertSent($said('Mention me with a question'));

    $send($activity('a2', '<at>Bot</at> what is on today?'), $token())->assertOk();
    $send($activity('a3', '', ['value' => ['button_id' => 'yes']]), $token())->assertOk();

    expect(array_column($this->destination->received, 'text'))->toBe(['what is on today?', '']);

    resolve(ChannelOutbox::class)->send(ChannelConversation::query()->sole(), new OutgoingMessage('Approve?', [new Button('yes', 'Yes')]));
    Http::assertSent(fn (HttpRequest $request): bool => ($request['attachments'][0]['content']['buttons'][0]['value']['button_id'] ?? null) === 'yes' && $request->hasHeader('Authorization', 'Bearer bot-token'));
});

it('installs Discord in a server, answers its ping, reads /ask and buttons, and posts replies as the bot', function (): void {
    $pair = sodium_crypto_sign_keypair();
    config()->set('channels.discord', ['application_id' => 'app-1', 'public_key' => bin2hex(sodium_crypto_sign_publickey($pair)), 'bot_token' => 'bot-tok', 'client_secret' => 'cs', 'permissions' => '0']);
    Http::fake([
        'discord.com/api/v10/oauth2/token' => Http::response(['access_token' => 'x', 'guild' => ['id' => 'G1', 'name' => 'Gamers']]),
        'discord.com/api/v10/applications/app-1/guilds/G1/commands' => Http::response(['id' => 'cmd']),
        'discord.com/api/v10/channels/C1/messages' => Http::response(['id' => 'm1']),
    ]);

    $link = $this->postJson("{$this->base}/discord/install")->assertOk()->json('data.url');
    parse_str((string) parse_url($link, PHP_URL_QUERY), $query);
    $this->get(route('hooks.channels.discord-oauth', ['code' => 'c', 'state' => $query['state']]))->assertRedirectContains('/oauth/channel-complete?');
    $this->postJson('/api/v1/channels/install/complete', ['code' => 'c', 'state' => $query['state']])->assertOk()->assertJsonPath('data.return_to', "/{$this->workspace->id}/settings/channels?discord=connected");
    ChannelAccount::query()->sole()->update(['destination' => 'fake_destination']);
    Http::assertSent(fn (HttpRequest $request): bool => $request->method() === 'PUT' && str_ends_with($request->url(), 'guilds/G1/commands') && array_column($request->data(), 'name') === ['ask', 'agents']);

    $url = route('hooks.channels.platform', ['kind' => 'discord']);
    $signed = function (array $body) use ($pair, $url): TestResponse {
        $json = json_encode($body);
        $timestamp = (string) time();

        return $this->call('POST', $url, [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_SIGNATURE_ED25519' => bin2hex(sodium_crypto_sign_detached($timestamp.$json, sodium_crypto_sign_secretkey($pair))), 'HTTP_X_SIGNATURE_TIMESTAMP' => $timestamp], $json);
    };

    $this->postJson($url, ['type' => 1], ['X-Signature-Ed25519' => str_repeat('0', 128), 'X-Signature-Timestamp' => '1'])->assertUnauthorized();
    $signed(['type' => 1])->assertOk()->assertExactJson(['type' => 1]);
    $signed(['type' => 2, 'id' => 'i1', 'guild_id' => 'G1', 'channel_id' => 'C1', 'member' => ['user' => ['id' => 'U1', 'username' => 'sam']], 'data' => ['name' => 'ask', 'options' => [['name' => 'question', 'value' => 'When is the raid?']]]])
        ->assertOk()->assertJsonPath('type', 4)->assertJsonPath('data.content', '> When is the raid?');
    $signed(['type' => 3, 'id' => 'i2', 'guild_id' => 'G1', 'channel_id' => 'C1', 'member' => ['user' => ['id' => 'U1']], 'data' => ['custom_id' => 'rsvp']])->assertOk()->assertExactJson(['type' => 6]);

    expect(array_column($this->destination->received, 'text'))->toBe(['When is the raid?', '']);

    resolve(ChannelOutbox::class)->send(ChannelConversation::query()->sole(), new OutgoingMessage('Saturday 8pm.', [new Button('rsvp', 'Count me in')]));
    Http::assertSent(fn (HttpRequest $request): bool => str_ends_with($request->url(), 'channels/C1/messages') && $request['components'][0]['components'][0]['custom_id'] === 'rsvp' && $request->hasHeader('Authorization', 'Bot bot-tok'));
});

/** Set up the platform Discord app with a fresh signing key, and get the key pair. */
function discordApp(): string
{
    $pair = sodium_crypto_sign_keypair();
    config()->set('channels.discord', ['application_id' => 'app-1', 'public_key' => bin2hex(sodium_crypto_sign_publickey($pair)), 'bot_token' => 'bot-tok', 'client_secret' => 'cs', 'permissions' => '0']);

    return $pair;
}

/** Send a signed Discord interaction from server G1, channel C1. */
function discordInteraction(object $test, string $pair, array $body): TestResponse
{
    static $number = 0;
    $json = (string) json_encode(['id' => 'i'.$number++, 'guild_id' => 'G1', 'channel_id' => 'C1', 'member' => ['user' => ['id' => 'U1', 'username' => 'sam']], ...$body]);
    $timestamp = (string) time();

    return $test->call('POST', route('hooks.channels.platform', ['kind' => 'discord']), [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_SIGNATURE_ED25519' => bin2hex(sodium_crypto_sign_detached($timestamp.$json, sodium_crypto_sign_secretkey($pair))), 'HTTP_X_SIGNATURE_TIMESTAMP' => $timestamp], $json);
}

it('turns /agents and the agent option of /ask into the words agents understand in a channel', function (): void {
    $pair = discordApp();
    ChannelAccount::query()->create(['workspace_id' => $this->workspace->id, 'kind' => 'discord', 'name' => 'Gamers', 'external_id' => 'G1', 'webhook_secret' => str_repeat('a', 64), 'destination' => 'fake_destination']);
    $agents = fn (string $subcommand, array $options = []): array => ['type' => 2, 'data' => ['name' => 'agents', 'options' => [['type' => 1, 'name' => $subcommand, 'options' => $options]]]];

    discordInteraction($this, $pair, $agents('list'))->assertOk()->assertJsonPath('data.content', '> /agents list');
    discordInteraction($this, $pair, $agents('use', [['name' => 'agent', 'value' => 'Sales bot']]))->assertOk()->assertJsonPath('data.content', '> /agents use Sales bot');
    discordInteraction($this, $pair, $agents('clear'))->assertOk();
    discordInteraction($this, $pair, ['type' => 2, 'data' => ['name' => 'ask', 'options' => [['name' => 'question', 'value' => 'When is the raid?'], ['name' => 'agent', 'value' => 'Sales bot']]]])
        ->assertOk()->assertJsonPath('data.content', '> When is the raid?');

    expect(array_column($this->destination->received, 'text'))->toBe(['agents', 'use Sales bot', 'clear', 'ask Sales bot: When is the raid?']);
});

it('suggests the workspace\'s published agents while a name is typed, and nothing for a server whose messages go elsewhere', function (): void {
    config()->set('ai.providers.anthropic', ['driver' => 'anthropic', 'key' => 'platform-anthropic']);
    $model = ModelCatalog::query()->create(['slug' => 'personal-assistant', 'display_name' => 'Default', 'brand' => 'anthropic', 'is_active' => true, 'is_internal' => true]);
    $model->routes()->create(['execution_provider' => 'anthropic', 'execution_model_id' => 'claude-x', 'priority' => 0, 'is_enabled' => true]);
    foreach (['Support', 'Sales bot', 'Salesforce helper'] as $name) {
        $id = $this->postJson("/api/v1/workspaces/{$this->workspace->id}/agents", ['name' => $name, 'instructions' => "You are {$name}."])->json('data.agent.id');
        $this->postJson("/api/v1/workspaces/{$this->workspace->id}/agents/{$id}/versions")->assertCreated();
    }
    $this->postJson("/api/v1/workspaces/{$this->workspace->id}/agents", ['name' => 'Sales draft', 'instructions' => 'Not published.']);
    $pair = discordApp();
    $account = ChannelAccount::query()->create(['workspace_id' => $this->workspace->id, 'kind' => 'discord', 'name' => 'Gamers', 'external_id' => 'G1', 'webhook_secret' => str_repeat('a', 64), 'destination' => 'agent']);
    $typing = ['type' => 4, 'data' => ['name' => 'agents', 'options' => [['type' => 1, 'name' => 'use', 'options' => [['name' => 'agent', 'value' => 'sales', 'focused' => true]]]]]];

    discordInteraction($this, $pair, $typing)->assertOk()->assertExactJson(['type' => 8, 'data' => ['choices' => [['name' => 'Sales bot', 'value' => 'Sales bot'], ['name' => 'Salesforce helper', 'value' => 'Salesforce helper']]]]);

    $account->update(['destination' => 'fake_destination']);

    discordInteraction($this, $pair, $typing)->assertOk()->assertExactJson(['type' => 8, 'data' => ['choices' => []]]);
    expect($this->destination->received)->toBe([]);
});

it('registers /ask and /agents in every installed server', function (): void {
    discordApp();
    Http::fake(['discord.com/api/v10/applications/app-1/guilds/*/commands' => Http::response([])]);
    ChannelAccount::query()->create(['workspace_id' => $this->workspace->id, 'kind' => 'discord', 'name' => 'Gamers', 'external_id' => 'G1', 'webhook_secret' => str_repeat('a', 64)]);
    ChannelAccount::query()->create(['workspace_id' => Workspace::factory()->create()->id, 'kind' => 'discord', 'name' => 'Raiders', 'external_id' => 'G2', 'webhook_secret' => str_repeat('b', 64)]);

    $this->artisan('channels:discord-commands')->assertSuccessful();

    Http::assertSentCount(2);
    Http::assertSent(fn (HttpRequest $request): bool => $request->method() === 'PUT' && str_ends_with($request->url(), 'guilds/G2/commands') && array_column($request->data(), 'name') === ['ask', 'agents']);
});

it('builds the Teams app package with the bot\'s manifest and icons, only once Teams is set up', function (): void {
    config()->set('channels.teams.app_id', '');
    $this->get("{$this->base}/teams/package")->assertNotFound();

    config()->set('channels.teams.app_id', '00000000-0000-0000-0000-000000000abc');
    $response = $this->get("{$this->base}/teams/package")->assertOk()->assertHeader('Content-Type', 'application/zip');

    $path = sys_get_temp_dir().'/teams-test-'.bin2hex(random_bytes(4)).'.zip';
    file_put_contents($path, $response->getContent());
    $zip = new ZipArchive;
    $zip->open($path);
    $manifest = json_decode((string) $zip->getFromName('manifest.json'), true);
    expect($manifest['id'])->toBe('00000000-0000-0000-0000-000000000abc')->and($manifest['bots'][0]['botId'])->toBe('00000000-0000-0000-0000-000000000abc')
        ->and($zip->locateName('color.png'))->not->toBeFalse()->and($zip->locateName('outline.png'))->not->toBeFalse();
    $zip->close();
    File::delete($path);
});

it('limits how often a member asks for a Teams connect code', function (): void {
    config()->set('channels.teams.app_id', 'bot-app');

    foreach (range(1, 10) as $attempt) {
        $this->postJson("{$this->base}/teams/connect-code")->assertOk();
    }

    $this->postJson("{$this->base}/teams/connect-code")->assertTooManyRequests();
});
