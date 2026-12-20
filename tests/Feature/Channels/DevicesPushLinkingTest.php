<?php

declare(strict_types=1);

use App\Enums\Channels\ChannelMessageStatus;
use App\Models\Auth\User;
use App\Models\Channels\ChannelAccount;
use App\Models\Channels\ChannelIdentity;
use App\Models\Channels\ChannelMessage;
use App\Models\Channels\Device;
use App\Models\Workspaces\Workspace;
use App\Services\Channels\ChannelDestinations;
use App\Services\Channels\ChannelManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Laravel\Passport\Passport;
use Tests\Fakes\FakeChannelDestination;
use Tests\Fakes\FakeChannelDriver;
use Tests\Fakes\FakeInboxNotice;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Http::preventStrayRequests();
    $this->workspace = Workspace::factory()->create();
    Passport::actingAs($this->workspace->owner);
});

/** Re-encode a JWT's raw ES256 signature as the DER OpenSSL verifies. */
function derSignature(string $raw): string
{
    $integer = function (string $half): string {
        $half = ltrim($half, "\x00");
        $half = ord($half[0]) > 0x7F ? "\x00{$half}" : $half;

        return "\x02".chr(strlen($half)).$half;
    };
    $body = $integer(substr($raw, 0, 32)).$integer(substr($raw, 32));

    return "\x30".chr(strlen($body)).$body;
}

it('registers, lists, changes and removes a member’s own devices, a reused push token moving with the phone', function (): void {
    $id = $this->postJson('/api/v1/devices', ['platform' => 'android', 'push_token' => 'tok-1', 'name' => 'Pixel', 'app_version' => '1.0.0'])->assertCreated()
        ->assertJsonPath('data.device.has_push', true)->assertJsonPath('data.device.channel', fn (string $channel): bool => str_starts_with($channel, 'private-device.'))->json('data.device.id');
    $this->getJson('/api/v1/devices')->assertOk()->assertJsonCount(1, 'data.devices')->assertJsonMissingPath('data.devices.0.push_token');

    $other = User::factory()->create();
    Passport::actingAs($other);
    $this->patchJson("/api/v1/devices/{$id}", ['push_enabled' => false])->assertNotFound();
    $this->postJson('/api/v1/devices', ['platform' => 'android', 'push_token' => 'tok-1'])->assertCreated()->assertJsonPath('data.device.id', $id);
    expect(Device::query()->sole()->user_id)->toBe($other->id);

    $this->patchJson("/api/v1/devices/{$id}", ['push_enabled' => false])->assertOk()->assertJsonPath('data.device.push_enabled', false);
    $this->deleteJson("/api/v1/devices/{$id}")->assertNoContent();
    expect(Device::query()->count())->toBe(0);
});

it('pushes inbox notifications through Firebase, forgetting a token Firebase no longer knows', function (): void {
    $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    openssl_pkey_export($key, $pem);
    config()->set('channels.push.fcm', ['project_id' => 'proj', 'service_account' => json_encode(['client_email' => 'push@proj.iam.gserviceaccount.com', 'private_key' => $pem])]);
    Http::fake([
        'oauth2.googleapis.com/token' => Http::response(['access_token' => 'g-token', 'expires_in' => 3600]),
        'fcm.googleapis.com/*' => Http::sequence()->push(['name' => 'ok'])->push(['error' => ['status' => 'NOT_FOUND']], 404),
    ]);
    $device = Device::query()->create(['user_id' => $this->workspace->owner_id, 'platform' => 'android', 'push_token' => 'tok-1']);
    Device::query()->create(['user_id' => $this->workspace->owner_id, 'platform' => 'desktop']);

    $this->workspace->owner->notify(new FakeInboxNotice($this->workspace->id));

    Http::assertSent(fn (HttpRequest $request): bool => str_contains($request->url(), 'projects/proj/messages:send') && $request['message']['token'] === 'tok-1'
        && $request['message']['notification']['title'] === 'A trigger was switched off' && $request['message']['data']['link'] === "/{$this->workspace->id}/settings/triggers" && $request->hasHeader('Authorization', 'Bearer g-token'));

    $this->workspace->owner->notify(new FakeInboxNotice($this->workspace->id));
    expect($device->refresh()->push_token)->toBeNull();
});

it('pushes to iPhones through Apple with an ES256 provider token', function (): void {
    $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
    openssl_pkey_export($key, $pem);
    config()->set('channels.push.apns', ['team_id' => 'TEAM', 'key_id' => 'KEY', 'private_key' => $pem, 'bundle_id' => 'io.agent1o1.app', 'production' => false]);
    Http::fake(['api.sandbox.push.apple.com/*' => Http::response('', 200)]);
    Device::query()->create(['user_id' => $this->workspace->owner_id, 'platform' => 'ios', 'push_token' => 'apple-tok']);

    $this->workspace->owner->notify(new FakeInboxNotice($this->workspace->id));

    Http::assertSent(function (HttpRequest $request) use ($key): bool {
        [$head, $body, $signature] = explode('.', substr($request->header('Authorization')[0], 7));
        $raw = base64_decode(strtr($signature, '-_', '+/'));

        return str_ends_with($request->url(), '/3/device/apple-tok') && $request->hasHeader('apns-topic', 'io.agent1o1.app') && $request['aps']['alert']['title'] === 'A trigger was switched off'
            && strlen($raw) === 64 && openssl_verify("{$head}.{$body}", derSignature($raw), openssl_pkey_get_details($key)['key'], OPENSSL_ALGO_SHA256) === 1;
    });
});

it('links a sender to a member with a one-time code sent from the service, refusing a code from another workspace', function (): void {
    $driver = new FakeChannelDriver;
    resolve(ChannelManager::class)->extend('telegram', static fn (): FakeChannelDriver => $driver);
    $destination = new FakeChannelDestination;
    resolve(ChannelDestinations::class)->register($destination);
    $base = "/api/v1/workspaces/{$this->workspace->id}/channels";
    $account = ChannelAccount::query()->findOrFail($this->postJson("{$base}/accounts", ['kind' => 'telegram', 'credentials' => ['token' => 'abc'], 'destination' => 'fake_destination'])->json('data.account.id'));
    $say = fn (string $id, string $text) => $this->postJson(route('hooks.channels', ['account' => $account->id, 'secret' => $account->webhook_secret]), ['messages' => [['id' => $id, 'from' => 'u1', 'chat' => 'c1', 'text' => $text]]], ['X-Fake-Signature' => 'ok'])->assertOk();

    $other = Workspace::factory()->create();
    Passport::actingAs($other->owner);
    $foreign = $this->postJson("/api/v1/workspaces/{$other->id}/channels/link-code")->json('data.code');
    Passport::actingAs($this->workspace->owner);
    $code = $this->postJson("{$base}/link-code")->assertOk()->json('data.code');

    $say('e1', "link {$foreign}");
    $say('e2', "link {$code}");
    $say('e3', "link {$code}");

    $identity = ChannelIdentity::query()->sole();
    expect($identity->user_id)->toBe($this->workspace->owner_id)
        ->and(array_column($driver->sent, 'text'))->sequence(
            fn ($text) => $text->toContain("didn't work"),
            fn ($text) => $text->toContain("Linked to {$this->workspace->owner->name}"),
            fn ($text) => $text->toContain("didn't work"),
        )
        ->and($destination->received)->toBe([])
        ->and(ChannelMessage::query()->where('direction', 'in')->pluck('status')->unique()->all())->toBe([ChannelMessageStatus::Ignored]);

    $this->getJson("{$base}/identities")->assertOk()->assertJsonPath('data.identities.0.kind', 'telegram');
    $this->deleteJson("{$base}/identities/{$identity->id}")->assertOk();
    expect($identity->refresh()->user_id)->toBeNull();
});

it('limits how often a member asks for a link code', function (): void {
    foreach (range(1, 10) as $attempt) {
        $this->postJson("/api/v1/workspaces/{$this->workspace->id}/channels/link-code")->assertOk();
    }

    $this->postJson("/api/v1/workspaces/{$this->workspace->id}/channels/link-code")->assertTooManyRequests();
});
