<?php

declare(strict_types=1);

use App\Data\Channels\Button;
use App\Data\Channels\OutgoingMessage;
use App\Enums\Channels\ChannelKind;
use App\Models\Channels\ChannelAccount;
use App\Models\Channels\ChannelConversation;
use App\Models\Workspaces\Workspace;
use App\Services\Channels\ChannelDestinations;
use App\Services\Channels\ChannelInstalls;
use App\Services\Channels\ChannelOutbox;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Laravel\Passport\Passport;
use Tests\Fakes\FakeChannelDestination;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Http::preventStrayRequests();
    config()->set('channels.slack', ['client_id' => 'cid', 'client_secret' => 'csecret', 'signing_secret' => str_repeat('p', 32), 'scopes' => 'chat:write']);
    $this->destination = new FakeChannelDestination;
    resolve(ChannelDestinations::class)->register($this->destination);
    $this->workspace = Workspace::factory()->create();
    $this->base = "/api/v1/workspaces/{$this->workspace->id}/channels";
    Passport::actingAs($this->workspace->owner);
});

/** Post a body to a URL signed the way Slack signs it. */
function slackCall(object $test, string $url, string $body, string $secret, string $type = 'application/json', ?int $at = null): TestResponse
{
    $at ??= time();

    $fields = [];

    if ($type !== 'application/json') {
        parse_str($body, $fields);
    }

    return $test->call('POST', $url, $fields, [], [], [
        'CONTENT_TYPE' => $type,
        'HTTP_X_SLACK_REQUEST_TIMESTAMP' => (string) $at,
        'HTTP_X_SLACK_SIGNATURE' => 'v0='.hash_hmac('sha256', "v0:{$at}:{$body}", $secret),
    ], $body);
}

it('connects a member’s own Slack app and reads DMs, mentions, known threads and button presses', function (): void {
    Http::fake([
        'slack.com/api/auth.test' => Http::response(['ok' => true, 'team_id' => 'T1', 'team' => 'Acme', 'user_id' => 'UBOT']),
        'slack.com/api/chat.postMessage' => Http::response(['ok' => true, 'ts' => '1700.1']),
    ]);
    $secret = str_repeat('s', 32);

    $this->postJson("{$this->base}/accounts", ['kind' => 'slack', 'destination' => 'fake_destination', 'credentials' => ['bot_token' => 'xoxb-123', 'signing_secret' => $secret]])->assertCreated()
        ->assertJsonPath('data.account.name', 'Acme')->assertJsonPath('data.account.external_id', 'T1');
    $account = ChannelAccount::query()->sole();
    $url = route('hooks.channels', ['account' => $account->id, 'secret' => $account->webhook_secret]);

    slackCall($this, $url, json_encode(['type' => 'url_verification', 'challenge' => 'abc']), $secret)->assertOk()->assertJsonPath('challenge', 'abc');
    slackCall($this, $url, json_encode(['type' => 'url_verification', 'challenge' => 'abc']), 'wrong-secret-wrong-secret')->assertUnauthorized();
    slackCall($this, $url, json_encode(['type' => 'event_callback', 'event_id' => 'Ev0', 'event' => ['type' => 'message', 'channel_type' => 'im', 'channel' => 'D1', 'user' => 'U1', 'ts' => '1.0', 'text' => 'hi']]), $secret, at: time() - 600)->assertUnauthorized();

    $event = fn (string $id, array $event): string => json_encode(['type' => 'event_callback', 'event_id' => $id, 'event' => $event]);
    slackCall($this, $url, $event('Ev1', ['type' => 'message', 'channel_type' => 'im', 'channel' => 'D1', 'user' => 'U1', 'ts' => '1.0', 'text' => 'hi in DM']), $secret)->assertOk();
    slackCall($this, $url, $event('Ev2', ['type' => 'app_mention', 'channel' => 'C1', 'user' => 'U1', 'ts' => '2.0', 'text' => '<@UBOT> status please']), $secret)->assertOk();
    slackCall($this, $url, $event('Ev3', ['type' => 'message', 'channel_type' => 'channel', 'channel' => 'C1', 'user' => 'U2', 'ts' => '2.5', 'thread_ts' => '2.0', 'text' => 'me too']), $secret)->assertOk();
    slackCall($this, $url, $event('Ev4', ['type' => 'message', 'channel_type' => 'channel', 'channel' => 'C1', 'user' => 'U2', 'ts' => '3.0', 'text' => 'unrelated chatter']), $secret)->assertOk();
    slackCall($this, $url, $event('Ev5', ['type' => 'message', 'channel_type' => 'im', 'channel' => 'D1', 'bot_id' => 'B1', 'user' => 'UBOT', 'ts' => '4.0', 'text' => 'my own reply']), $secret)->assertOk();
    slackCall($this, $url, 'payload='.urlencode(json_encode(['type' => 'block_actions', 'trigger_id' => 'tr1', 'user' => ['id' => 'U1'], 'container' => ['channel_id' => 'D1'], 'actions' => [['action_id' => 'approve:1', 'value' => 'approve:1']]])), $secret, 'application/x-www-form-urlencoded')->assertOk();

    expect(array_column($this->destination->received, 'text'))->toBe(['hi in DM', 'status please', 'me too', ''])
        ->and(ChannelConversation::query()->pluck('thread_key')->sort()->values()->all())->toBe(['C1:2.0', 'D1']);

    resolve(ChannelOutbox::class)->send(ChannelConversation::query()->where('thread_key', 'C1:2.0')->sole(), new OutgoingMessage('On it', [new Button('ok', 'OK')]));
    Http::assertSent(fn (HttpRequest $request): bool => str_ends_with($request->url(), 'chat.postMessage') && $request['channel'] === 'C1' && $request['thread_ts'] === '2.0' && $request['blocks'][1]['elements'][0]['value'] === 'ok' && $request->hasHeader('Authorization', 'Bearer xoxb-123'));
});

it('sends the member back to the app page the Slack install started from, and only to a page in the app', function (): void {
    Http::fake(['slack.com/api/oauth.v2.access' => Http::response(['ok' => true, 'access_token' => 'xoxb-platform', 'bot_user_id' => 'UBOT', 'team' => ['id' => 'T9', 'name' => 'Globex']])]);
    $this->postJson("{$this->base}/slack/install", ['return_to' => '//evil.test'])->assertJsonValidationErrors('return_to');

    $link = $this->postJson("{$this->base}/slack/install", ['return_to' => "/{$this->workspace->id}/agents/a1?tab=channels"])->assertOk()->json('data.url');
    parse_str((string) parse_url($link, PHP_URL_QUERY), $query);

    $this->get(route('hooks.channels.slack-oauth', ['error' => 'access_denied', 'state' => $query['state']]))
        ->assertRedirect(config('app.frontend_url')."/{$this->workspace->id}/agents/a1?tab=channels&slack=cancelled");
    $this->postJson('/api/v1/channels/install/complete', ['code' => 'c1', 'state' => $query['state']])
        ->assertOk()->assertJsonPath('data.return_to', "/{$this->workspace->id}/agents/a1?tab=channels&slack=connected");
});

it('installs the platform Slack app by OAuth and routes its shared events by team', function (): void {
    Http::fake(['slack.com/api/oauth.v2.access' => Http::response(['ok' => true, 'access_token' => 'xoxb-platform', 'bot_user_id' => 'UBOT', 'team' => ['id' => 'T9', 'name' => 'Globex']])]);

    $link = $this->postJson("{$this->base}/slack/install")->assertOk()->json('data.url');
    parse_str((string) parse_url($link, PHP_URL_QUERY), $query);

    $this->get(route('hooks.channels.slack-oauth', ['code' => 'c1', 'state' => 'tampered']))->assertStatus(400);
    $this->get(route('hooks.channels.slack-oauth', ['code' => 'c1', 'state' => $query['state']]))
        ->assertRedirect(config('app.frontend_url').'/oauth/channel-complete?'.http_build_query(['state' => $query['state'], 'code' => 'c1']));
    expect(ChannelAccount::query()->exists())->toBeFalse();

    $this->postJson('/api/v1/channels/install/complete', ['code' => 'c1', 'state' => $query['state']])
        ->assertOk()->assertJsonPath('data.return_to', "/{$this->workspace->id}/settings/channels?slack=connected");

    $account = ChannelAccount::query()->sole();
    expect($account->name)->toBe('Globex')->and($account->credential('bot_token'))->toBe('xoxb-platform')->and($account->settings['platform'])->toBeTrue();

    $other = Workspace::factory()->create();
    Passport::actingAs($other->owner);
    $state = resolve(ChannelInstalls::class)->start(ChannelKind::Slack, $other, $other->owner, null);
    $this->postJson('/api/v1/channels/install/complete', ['code' => 'c2', 'state' => $state])
        ->assertUnprocessable()->assertJsonPath('message', 'This Slack team is already connected to another workspace.');

    $account->update(['destination' => 'fake_destination']);
    $platform = route('hooks.channels.platform', ['kind' => 'slack']);
    $shared = str_repeat('p', 32);

    slackCall($this, $platform, json_encode(['type' => 'url_verification', 'challenge' => 'zz']), $shared)->assertOk()->assertJsonPath('challenge', 'zz');
    slackCall($this, $platform, json_encode(['type' => 'event_callback', 'team_id' => 'T9', 'event_id' => 'E1', 'event' => ['type' => 'message', 'channel_type' => 'im', 'channel' => 'D9', 'user' => 'U9', 'ts' => '1.0', 'text' => 'hello platform']]), $shared)->assertOk();
    slackCall($this, $platform, json_encode(['type' => 'event_callback', 'team_id' => 'TUNKNOWN', 'event_id' => 'E2', 'event' => ['type' => 'message', 'channel_type' => 'im', 'channel' => 'D1', 'user' => 'U1', 'ts' => '1.0', 'text' => 'nobody']]), $shared)->assertOk();

    expect(array_column($this->destination->received, 'text'))->toBe(['hello platform']);
});

it('gives the manifest to create a member’s own Slack app, then the one with its webhook once connected', function (): void {
    config()->set('channels.slack.scopes', 'commands,chat:write,app_mentions:read,assistant:write');
    Http::fake(['slack.com/api/auth.test' => Http::response(['ok' => true, 'team_id' => 'T1', 'team' => 'Acme', 'user_id' => 'UBOT'])]);

    $first = $this->getJson("{$this->base}/slack/manifest?name=Support Bot")->assertOk()->assertJsonPath('data.complete', false)->json('data.manifest');
    expect($first['display_information']['name'])->toBe('Support Bot')->and($first['oauth_config']['scopes']['bot'])->toBe(['chat:write', 'app_mentions:read', 'assistant:write'])
        ->and($first['settings'])->not->toHaveKey('event_subscriptions');

    $this->postJson("{$this->base}/accounts", ['kind' => 'slack', 'destination' => 'fake_destination', 'credentials' => ['bot_token' => 'xoxb-123', 'signing_secret' => str_repeat('s', 32)]])->assertCreated();
    $account = ChannelAccount::query()->sole();
    $url = route('hooks.channels', ['account' => $account->id, 'secret' => $account->webhook_secret]);

    $this->getJson("{$this->base}/slack/manifest?account={$account->id}")->assertOk()->assertJsonPath('data.complete', true)
        ->assertJsonPath('data.manifest.display_information.name', 'Acme')
        ->assertJsonPath('data.manifest.settings.event_subscriptions.request_url', $url)->assertJsonPath('data.manifest.settings.interactivity.request_url', $url);

    $account->update(['settings' => ['platform' => true]]);
    $this->getJson("{$this->base}/slack/manifest?account={$account->id}")->assertNotFound();
    $this->getJson('/api/v1/workspaces/'.Workspace::factory()->create()->id."/channels/slack/manifest?account={$account->id}")->assertForbidden();
});
