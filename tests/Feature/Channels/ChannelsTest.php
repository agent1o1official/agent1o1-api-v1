<?php

declare(strict_types=1);

use App\Data\Channels\OutgoingMessage;
use App\Enums\Channels\ChannelMessageStatus;
use App\Enums\Workspaces\Role;
use App\Models\Auth\User;
use App\Models\Channels\ChannelAccount;
use App\Models\Channels\ChannelConversation;
use App\Models\Channels\ChannelIdentity;
use App\Models\Channels\ChannelMessage;
use App\Models\Workspaces\AuditLog;
use App\Models\Workspaces\Workspace;
use App\Services\Channels\ChannelDestinations;
use App\Services\Channels\ChannelManager;
use App\Services\Channels\ChannelOutbox;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;
use Tests\Fakes\FakeChannelDestination;
use Tests\Fakes\FakeChannelDriver;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $driver = $this->driver = new FakeChannelDriver;
    resolve(ChannelManager::class)->extend('telegram', static fn (): FakeChannelDriver => $driver);
    $this->destination = new FakeChannelDestination;
    resolve(ChannelDestinations::class)->register($this->destination);
    $this->workspace = Workspace::factory()->create();
    $this->base = "/api/v1/workspaces/{$this->workspace->id}/channels";
    Passport::actingAs($this->workspace->owner);
});

/** Connect a fake bot through the API. */
function connectBot(object $test, string $token = 'abc', ?string $destination = 'fake_destination'): ChannelAccount
{
    $id = $test->postJson("{$test->base}/accounts", ['kind' => 'telegram', 'credentials' => ['token' => $token], 'destination' => $destination, 'destination_id' => 'agent-1'])->assertCreated()->json('data.account.id');

    return ChannelAccount::query()->findOrFail($id);
}

/** Call an account's webhook with messages. */
function deliver(object $test, ChannelAccount $account, array $messages, string $signature = 'ok'): object
{
    return $test->postJson(route('hooks.channels', ['account' => $account->id, 'secret' => $account->webhook_secret]), ['messages' => $messages], ['X-Fake-Signature' => $signature]);
}

it('connects an account through its driver without exposing its secrets, and refuses one already connected', function (): void {
    $response = $this->postJson("{$this->base}/accounts", ['kind' => 'telegram', 'credentials' => ['token' => 'abc']])->assertCreated()
        ->assertJsonPath('data.account.external_id', 'bot-abc')->assertJsonPath('data.account.name', 'Fake bot');

    $account = ChannelAccount::query()->sole();
    expect($response->json('data.account'))->not->toHaveKeys(['credentials', 'webhook_secret'])
        ->and($account->credential('token'))->toBe('abc')
        ->and($this->driver->connectedWebhook)->toContain("/hooks/channels/{$account->id}/{$account->webhook_secret}")
        ->and(AuditLog::query()->where('action', 'channel_account.connected')->exists())->toBeTrue();

    $this->postJson("{$this->base}/accounts", ['kind' => 'telegram', 'credentials' => ['token' => 'abc']])->assertUnprocessable()->assertJsonPath('message', 'This Telegram account is already connected to a workspace. Disconnect it there first.');
    expect($this->driver->connectedWebhook)->toContain("/hooks/channels/{$account->id}/{$account->webhook_secret}");
    $this->postJson("{$this->base}/accounts", ['kind' => 'telegram', 'credentials' => ['token' => 'bad']])->assertUnprocessable();
    $this->postJson("{$this->base}/accounts", ['kind' => 'telegram', 'credentials' => []])->assertJsonValidationErrors('credentials.token');
    $this->postJson("{$this->base}/accounts", ['kind' => 'discord', 'credentials' => []])->assertUnprocessable()->assertJsonPath('message', 'Install Discord from Settings → Channels → Discord.');
});

it('takes a webhook once per event, signed, and routes it to the account destination', function (): void {
    $account = connectBot($this);
    $message = ['id' => 'e1', 'from' => 'u1', 'chat' => 'c1', 'text' => 'Hello', 'name' => 'Sam'];

    $this->getJson(route('hooks.channels', ['account' => $account->id, 'secret' => $account->webhook_secret]).'?challenge=xyz')->assertOk()->assertSee('xyz');
    $this->postJson(route('hooks.channels', ['account' => $account->id, 'secret' => str_repeat('a', 64)]), [])->assertNotFound();
    deliver($this, $account, [$message], 'forged')->assertUnauthorized();

    deliver($this, $account, [$message])->assertOk();
    deliver($this, $account, [$message])->assertOk();

    $conversation = ChannelConversation::query()->sole();
    expect($this->destination->received)->toBe([['conversation' => $conversation->id, 'text' => 'Hello']])
        ->and(ChannelMessage::query()->sole()->status)->toBe(ChannelMessageStatus::Routed)
        ->and($conversation->destination)->toBe('fake_destination')
        ->and($conversation->destination_id)->toBe('agent-1')
        ->and($conversation->context)->toBe(['chat_id' => 'c1'])
        ->and($conversation->identity->display_name)->toBe('Sam');

    $this->getJson("{$this->base}/accounts/{$account->id}/conversations")->assertOk()->assertJsonPath('data.0.identity.display_name', 'Sam');
    $this->getJson("{$this->base}/accounts/{$account->id}/conversations/{$conversation->id}")->assertOk()->assertJsonPath('data.conversation.messages.0.text', 'Hello');
});

it('routes a linked member to the destination for members, and keeps other strangers as ignored', function (): void {
    config()->set('channels.linked_destination', 'fake_destination');
    $account = connectBot($this, destination: null);
    ChannelIdentity::query()->create(['account_id' => $account->id, 'external_user_id' => 'member', 'user_id' => $this->workspace->owner_id, 'linked_at' => now()]);

    deliver($this, $account, [['id' => 'e1', 'from' => 'member', 'chat' => 'c1', 'text' => 'Hi Orb'], ['id' => 'e2', 'from' => 'stranger', 'chat' => 'c2', 'text' => 'Who are you?']])->assertOk();

    expect($this->destination->received)->toHaveCount(1)
        ->and(ChannelMessage::query()->where('text', 'Who are you?')->value('status'))->toBe(ChannelMessageStatus::Ignored);
});

it('ignores a paused account, and lets only managers connect or change accounts', function (): void {
    $account = connectBot($this);
    $this->patchJson("{$this->base}/accounts/{$account->id}", ['status' => 'paused'])->assertOk();
    deliver($this, $account, [['id' => 'e1', 'from' => 'u1', 'chat' => 'c1', 'text' => 'Hello']])->assertOk();
    expect(ChannelMessage::query()->count())->toBe(0);

    $member = User::factory()->create();
    $this->workspace->members()->create(['user_id' => $member->id, 'role' => Role::Member, 'joined_at' => now()]);
    Passport::actingAs($member);
    $this->getJson("{$this->base}/accounts")->assertOk()->assertJsonCount(1, 'data.accounts');
    $this->postJson("{$this->base}/accounts", ['kind' => 'telegram', 'credentials' => ['token' => 'x']])->assertForbidden();
    $this->deleteJson("{$this->base}/accounts/{$account->id}")->assertForbidden();

    Passport::actingAs($this->workspace->owner);
    $this->deleteJson("{$this->base}/accounts/{$account->id}")->assertNoContent();
    expect(ChannelAccount::query()->count())->toBe(0);
});

it('sends through the driver once per key, and marks a send failed when the service refuses it', function (): void {
    $account = connectBot($this);
    deliver($this, $account, [['id' => 'e1', 'from' => 'u1', 'chat' => 'c1', 'text' => 'Hello']]);
    $conversation = ChannelConversation::query()->sole();
    $outbox = resolve(ChannelOutbox::class);

    $sent = $outbox->send($conversation, new OutgoingMessage('Hi Sam'), 'reply:1');
    $outbox->send($conversation, new OutgoingMessage('Hi Sam'), 'reply:1');

    expect($this->driver->sent)->toBe([['conversation' => $conversation->id, 'text' => 'Hi Sam']])
        ->and($sent->refresh()->status)->toBe(ChannelMessageStatus::Sent)
        ->and($sent->external_message_id)->toBe('msg-1')
        ->and($conversation->refresh()->last_outbound_at)->not->toBeNull();

    $this->driver->failSends = true;
    expect(fn () => $outbox->send($conversation, new OutgoingMessage('Again')))->toThrow(RuntimeException::class);
    expect(ChannelMessage::query()->where('text', 'Again')->value('status'))->toBe(ChannelMessageStatus::Failed);
});

it('limits how often a member tries to connect a channel account', function (): void {
    foreach (range(1, 10) as $attempt) {
        $this->postJson("{$this->base}/accounts", ['kind' => 'telegram'])->assertUnprocessable();
    }

    $this->postJson("{$this->base}/accounts", ['kind' => 'telegram'])->assertTooManyRequests();
});

it('refuses to hand messages to an agent deployment of another workspace', function (): void {
    $account = connectBot($this);

    $this->patchJson("{$this->base}/accounts/{$account->id}", ['destination' => 'fake_destination', 'destination_id' => 'anything'])->assertOk();
    $this->postJson("{$this->base}/accounts", ['kind' => 'telegram', 'credentials' => ['token' => 'x'], 'destination_id' => (string) Str::uuid7(), 'destination' => 'agent'])
        ->assertJsonValidationErrors('destination_id');
});

it('keeps another member\'s chat with Orb out of the conversations others can read', function (): void {
    $account = connectBot($this);
    $identity = ChannelIdentity::query()->create(['account_id' => $account->id, 'external_user_id' => 'u1', 'user_id' => $this->workspace->owner_id, 'linked_at' => now()]);
    $conversation = ChannelConversation::query()->create(['workspace_id' => $this->workspace->id, 'account_id' => $account->id, 'identity_id' => $identity->id, 'thread_key' => 'c1', 'destination' => 'orb']);
    $url = "{$this->base}/accounts/{$account->id}/conversations";

    $this->getJson($url)->assertOk()->assertJsonCount(1, 'data');

    $member = User::factory()->create();
    $this->workspace->members()->create(['user_id' => $member->id, 'role' => Role::Member, 'joined_at' => now()]);
    Passport::actingAs($member);

    $this->getJson($url)->assertOk()->assertJsonCount(0, 'data');
    $this->getJson("{$url}/{$conversation->id}")->assertNotFound();
});
