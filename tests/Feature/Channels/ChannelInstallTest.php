<?php

declare(strict_types=1);

use App\Enums\Channels\ChannelKind;
use App\Models\Auth\User;
use App\Models\Channels\ChannelAccount;
use App\Models\Workspaces\Workspace;
use App\Services\Channels\ChannelInstalls;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Http::preventStrayRequests();
    config()->set('channels.slack', ['client_id' => 'cid', 'client_secret' => 'csecret', 'signing_secret' => str_repeat('p', 32), 'scopes' => 'chat:write']);
    config()->set('channels.discord', ['application_id' => 'app-1', 'public_key' => str_repeat('0', 64), 'bot_token' => 'bot-tok', 'client_secret' => 'cs', 'permissions' => '0']);
    Http::fake([
        'slack.com/api/oauth.v2.access' => Http::response(['ok' => true, 'access_token' => 'xoxb-platform', 'bot_user_id' => 'UBOT', 'team' => ['id' => 'T9', 'name' => 'Globex']]),
        'discord.com/api/v10/oauth2/token' => Http::response(['access_token' => 'x', 'guild' => ['id' => 'G1', 'name' => 'Gamers']]),
        'discord.com/api/v10/applications/app-1/guilds/G1/commands' => Http::response(['id' => 'cmd']),
    ]);
    $this->workspace = Workspace::factory()->create();
    $this->start = fn (ChannelKind $kind): string => resolve(ChannelInstalls::class)->start($kind, $this->workspace, $this->workspace->owner, null);
    $this->complete = fn (string $state) => $this->postJson('/api/v1/channels/install/complete', ['state' => $state, 'code' => 'c1']);
});

it('never connects the team of someone who was sent another member\'s install link', function (ChannelKind $kind): void {
    $state = ($this->start)($kind);

    $this->get(route("hooks.channels.{$kind->value}-oauth", ['state' => $state, 'code' => 'c1']))->assertRedirectContains('/oauth/channel-complete?');
    ($this->complete)($state)->assertUnauthorized();

    Passport::actingAs(User::factory()->create());
    ($this->complete)($state)->assertUnprocessable()->assertJsonPath('message', 'This install was started from a different account. Sign in as that account, or start again.');

    expect(ChannelAccount::query()->exists())->toBeFalse();
    Http::assertNothingSent();
})->with([ChannelKind::Slack, ChannelKind::Discord]);

it('finishes an install once, and not after ten minutes', function (): void {
    Passport::actingAs($this->workspace->owner);
    $state = ($this->start)(ChannelKind::Slack);

    ($this->complete)($state)->assertOk()->assertJsonPath('data.account.name', 'Globex');
    ($this->complete)($state)->assertUnprocessable();

    $late = ($this->start)(ChannelKind::Slack);
    $this->travel(11)->minutes();
    ($this->complete)($late)->assertUnprocessable();
    Http::assertSentCount(1);
});

it('refuses a member who may no longer connect channels, and a suspended workspace', function (Closure $change): void {
    Passport::actingAs($this->workspace->owner);
    $state = ($this->start)(ChannelKind::Slack);
    $change($this->workspace);

    ($this->complete)($state)->assertUnprocessable();

    expect(ChannelAccount::query()->exists())->toBeFalse();
    Http::assertNothingSent();
})->with([
    'left the workspace' => function (Workspace $workspace): void {
        $workspace->members()->where('user_id', $workspace->owner_id)->delete();
        $workspace->forceFill(['owner_id' => User::factory()->create()->id])->save();
    },
    'suspended' => fn (Workspace $workspace) => $workspace->forceFill(['suspended_at' => now()])->save(),
]);

it('refuses a state on the other service\'s callback, and one that is not text', function (): void {
    $this->get(route('hooks.channels.discord-oauth', ['state' => ($this->start)(ChannelKind::Slack), 'code' => 'c1']))->assertStatus(400);
    $this->get(route('hooks.channels.slack-oauth', ['state' => ['x'], 'code' => 'c1']))->assertStatus(400);
});
