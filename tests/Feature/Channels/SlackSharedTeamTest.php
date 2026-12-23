<?php

declare(strict_types=1);

use App\Models\Channels\ChannelAccount;
use App\Models\Workspaces\Workspace;
use App\Services\Channels\ChannelDestinations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Laravel\Passport\Passport;
use Tests\Fakes\FakeChannelDestination;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Http::preventStrayRequests();
    Http::fake([
        'slack.com/api/oauth.v2.access' => Http::response(['ok' => true, 'access_token' => 'xoxb-platform', 'bot_user_id' => 'UMAIN', 'team' => ['id' => 'T1', 'name' => 'Acme']]),
        'slack.com/api/auth.test' => fn ($request) => Http::response(['ok' => true, 'team_id' => 'T1', 'team' => 'Acme', 'user_id' => $request->hasHeader('Authorization', 'Bearer xoxb-support') ? 'USUPPORT' : 'USALES']),
    ]);
    config()->set('channels.slack', ['client_id' => 'cid', 'client_secret' => 'csecret', 'signing_secret' => str_repeat('p', 32), 'scopes' => 'chat:write']);
    $this->destination = new FakeChannelDestination;
    resolve(ChannelDestinations::class)->register($this->destination);
    $this->workspace = Workspace::factory()->create();
    $this->base = "/api/v1/workspaces/{$this->workspace->id}/channels";
    Passport::actingAs($this->workspace->owner);
});

/** Install the platform's Slack app in the team. */
function installSharedSlackApp(object $test): ChannelAccount
{
    $state = Crypt::encrypt(['workspace_id' => $test->workspace->id, 'user_id' => $test->workspace->owner_id, 'expires' => time() + 60]);
    $test->get(route('hooks.channels.slack-oauth', ['code' => 'c1', 'state' => $state]))->assertRedirectContains('slack=connected');

    $account = ChannelAccount::query()->where('app_key', '')->sole();
    $account->update(['destination' => 'fake_destination']);

    return $account;
}

/** Connect a member's own Slack app in the same team. */
function connectOwnSlackApp(object $test, string $token = 'xoxb-sales'): ChannelAccount
{
    return ChannelAccount::query()->findOrFail($test->postJson("{$test->base}/accounts", ['kind' => 'slack', 'destination' => 'fake_destination', 'credentials' => ['bot_token' => $token, 'signing_secret' => str_repeat('s', 32)]])->assertCreated()->json('data.account.id'));
}

/** Send a channel message to an app the way Slack does. */
function slackSays(object $test, ChannelAccount $account, string $text, string $ts, string $type = 'message'): void
{
    static $event = 0;
    $isShared = $account->usesPlatformApp();
    $body = json_encode(['type' => 'event_callback', 'team_id' => 'T1', 'event_id' => 'Ev'.++$event, 'event' => ['type' => $type, 'channel_type' => 'channel', 'channel' => 'C1', 'user' => 'U1', 'ts' => $ts, 'text' => $text, ...$ts === '1.0' ? [] : ['thread_ts' => '1.0']]], JSON_THROW_ON_ERROR);
    $secret = str_repeat($isShared ? 'p' : 's', 32);
    $url = $isShared ? route('hooks.channels.platform', ['kind' => 'slack']) : route('hooks.channels', ['account' => $account->id, 'secret' => $account->webhook_secret]);
    $at = time();

    $test->call('POST', $url, [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_SLACK_REQUEST_TIMESTAMP' => (string) $at, 'HTTP_X_SLACK_SIGNATURE' => 'v0='.hash_hmac('sha256', "v0:{$at}:{$body}", $secret)], $body)->assertOk();
}

it('connects the platform app and members\' own apps to one Slack team, in either order', function (bool $ownFirst): void {
    if ($ownFirst) {
        $sales = connectOwnSlackApp($this);
        $shared = installSharedSlackApp($this);
    } else {
        $shared = installSharedSlackApp($this);
        $sales = connectOwnSlackApp($this);
    }

    $support = connectOwnSlackApp($this, 'xoxb-support');

    expect(ChannelAccount::query()->pluck('external_id')->all())->toBe(['T1', 'T1', 'T1'])
        ->and($shared->fresh()->credential('bot_token'))->toBe('xoxb-platform')
        ->and($sales->fresh()->credential('bot_token'))->toBe('xoxb-sales')
        ->and($sales->fresh()->usesPlatformApp())->toBeFalse()
        ->and($support->credential('bot_token'))->toBe('xoxb-support');
})->with(['own app first' => true, 'platform app first' => false]);

it('refuses to connect the same own app twice, or to swap in the keys of another connected one', function (): void {
    $sales = connectOwnSlackApp($this);
    connectOwnSlackApp($this, 'xoxb-support');

    $this->postJson("{$this->base}/accounts", ['kind' => 'slack', 'destination' => 'fake_destination', 'credentials' => ['bot_token' => 'xoxb-sales', 'signing_secret' => str_repeat('s', 32)]])
        ->assertUnprocessable()->assertJsonPath('message', 'This Slack account is already connected to a workspace. Disconnect it there first.');
    $this->putJson("{$this->base}/accounts/{$sales->id}/credentials", ['credentials' => ['bot_token' => 'xoxb-support']])
        ->assertUnprocessable()->assertJsonPath('message', 'Those keys are for another Slack account that is already connected.');

    expect(ChannelAccount::query()->count())->toBe(2)->and($sales->fresh()->credential('bot_token'))->toBe('xoxb-sales');
});

it('keeps the other app quiet in a thread both know: the one mentioned or last spoken to answers', function (): void {
    $shared = installSharedSlackApp($this);
    $sales = connectOwnSlackApp($this);
    $both = function (string $text, string $ts) use ($shared, $sales): void {
        slackSays($this, $shared, $text, $ts);
        slackSays($this, $sales, $text, $ts);
    };

    slackSays($this, $shared, '<@UMAIN> start', '1.0', 'app_mention');
    $this->travel(5)->seconds();
    $both('<@USALES> price?', '1.1');
    slackSays($this, $sales, '<@USALES> price?', '1.1', 'app_mention');
    $this->travel(5)->seconds();
    $both('and for ten?', '1.2');
    $this->travel(5)->seconds();
    $both('<@UMAIN> thanks', '1.3');
    slackSays($this, $shared, '<@UMAIN> thanks', '1.3', 'app_mention');
    $this->travel(5)->seconds();
    $both('bye', '1.4');

    expect(array_column($this->destination->received, 'text'))->toBe(['start', 'price?', 'and for ten?', 'thanks', 'bye']);
});
