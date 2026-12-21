<?php

declare(strict_types=1);

use App\Ai\Agents\Runtime\RuntimeAgent;
use App\Enums\Channels\ChannelMessageStatus;
use App\Enums\Runtime\TurnStatus;
use App\Jobs\Channels\SendChannelMessageJob;
use App\Models\Ai\ModelCatalog;
use App\Models\Billing\Plan;
use App\Models\Channels\ChannelAccount;
use App\Models\Channels\ChannelConversation;
use App\Models\Channels\ChannelIdentity;
use App\Models\Channels\ChannelMessage;
use App\Models\Orb\Thread;
use App\Models\Runtime\Session;
use App\Models\Workspaces\Workspace;
use App\Services\Channels\ChannelManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    config()->set('ai.providers.anthropic', ['driver' => 'anthropic', 'key' => 'platform-anthropic']);
    config()->set('ai.pricing.price_enforcement', 'off');
    $model = ModelCatalog::query()->create(['slug' => 'personal-assistant', 'display_name' => 'Orb', 'brand' => 'anthropic', 'is_active' => true, 'is_internal' => true]);
    $model->routes()->create(['execution_provider' => 'anthropic', 'execution_model_id' => 'claude-x', 'priority' => 0, 'is_enabled' => true]);
    Http::fake(['api.twilio.com/*' => Http::response(['sid' => 'SM9'])]);
    $this->workspace = Workspace::factory()->create();
    $this->account = ChannelAccount::query()->create(['workspace_id' => $this->workspace->id, 'kind' => 'sms', 'name' => 'Text line', 'external_id' => '+15550100', 'destination' => 'orb', 'credentials' => ['account_sid' => 'AC'.str_repeat('a', 32), 'auth_token' => str_repeat('t', 32), 'phone_number' => '+15550100'], 'webhook_secret' => str_repeat('w', 64)]);
    ChannelIdentity::query()->create(['account_id' => $this->account->id, 'external_user_id' => '+15550123', 'phone' => '+15550123', 'user_id' => $this->workspace->owner_id, 'linked_at' => now()]);
});

/** Text Orb from the member's linked number, signed the way Twilio signs it. */
function textOrb(object $test, string $body, string $sid): void
{
    $url = route('hooks.channels', ['account' => $test->account->id, 'secret' => $test->account->webhook_secret]);
    $fields = ['Body' => $body, 'From' => '+15550123', 'MessageSid' => $sid];
    ksort($fields);
    $signature = base64_encode(hash_hmac('sha1', $url.implode('', array_map(fn (string $key, string $value): string => $key.$value, array_keys($fields), $fields)), str_repeat('t', 32), true));
    $test->post($url, $fields, ['X-Twilio-Signature' => $signature])->assertOk();
}

/** Get the texts sent back. */
function textsSent(): array
{
    return Http::recorded(fn (HttpRequest $request): bool => str_ends_with($request->url(), 'Messages.json'))->map(fn (array $pair): string => (string) $pair[0]['Body'])->values()->all();
}

it('answers texts only on a plan that includes them, up to a daily limit, splitting long replies', function (): void {
    textOrb($this, 'hello', 'SM1');
    expect(textsSent())->toHaveCount(1)->and(textsSent()[0])->toContain('isn\'t part of this workspace\'s plan');

    Plan::factory()->create(['slug' => 'free', 'is_active' => true, 'features' => ['assistant_sms' => true]]);
    config()->set('channels.sms.orb_daily_messages', 2);
    RuntimeAgent::fake([str_repeat('All about your week. ', 120), 'Short.']);

    textOrb($this, 'my week?', 'SM2');
    $parts = array_slice(textsSent(), 1);
    expect($parts)->toHaveCount(2)
        ->and($parts[0])->toEndWith('(1/2)')
        ->and(mb_strlen($parts[0]))->toBeLessThanOrEqual(1600)
        ->and($parts[1])->toEndWith('(2/2)');

    textOrb($this, 'again', 'SM3');
    textOrb($this, 'once more', 'SM4');
    expect(last(textsSent()))->toContain('today\'s limit');
});

it('lets a workspace without a number text Orb on the platform\'s shared number, signed and within limits', function (): void {
    config()->set('channels.sms.platform', [...config()->array('channels.sms.platform'), 'account_sid' => 'AC'.str_repeat('b', 32), 'auth_token' => str_repeat('p', 32), 'phone_number' => '+15559999', 'signature' => '— Orb', 'per_minute' => 1, 'per_hour' => 200]);
    Plan::factory()->create(['slug' => 'free', 'is_active' => true, 'features' => ['assistant_sms' => true]]);
    $other = Workspace::factory()->create();
    $member = $other->owner;
    Passport::actingAs($member);

    $this->postJson("/api/v1/workspaces/{$other->id}/channels/phone-link", ['phone' => '+15550777'])->assertSuccessful();
    $hidden = ChannelAccount::query()->where('workspace_id', $other->id)->sole();
    expect($hidden->settings['platform'])->toBeTrue()
        ->and(Http::recorded(fn (HttpRequest $request): bool => str_contains($request->url(), 'AC'.str_repeat('b', 32)) && $request['From'] === '+15559999'))->toHaveCount(1);

    ChannelIdentity::query()->create(['account_id' => $hidden->id, 'external_user_id' => '+15550777', 'phone' => '+15550777', 'user_id' => $member->id, 'linked_at' => now()]);
    $member->forceFill(['current_workspace_id' => $other->id])->save();
    RuntimeAgent::fake(['Hi there.']);
    $url = route('hooks.channels.platform', ['kind' => 'sms']);
    $text = function (string $body, string $sid) use ($url): void {
        $fields = ['Body' => $body, 'From' => '+15550777', 'MessageSid' => $sid, 'To' => '+15559999'];
        ksort($fields);
        $signature = base64_encode(hash_hmac('sha1', $url.implode('', array_map(fn (string $key, string $value): string => $key.$value, array_keys($fields), $fields)), str_repeat('p', 32), true));
        $this->post($url, $fields, ['X-Twilio-Signature' => $signature])->assertOk();
    };

    $text('hello', 'SM1');
    $text('too soon', 'SM2');
    $replies = Http::recorded(fn (HttpRequest $request): bool => str_ends_with($request->url(), 'Messages.json') && $request['To'] === '+15550777' && ! str_contains((string) $request['Body'], 'code'));
    expect($replies)->toHaveCount(1)
        ->and((string) $replies->first()[0]['Body'])->toBe("Hi there.\n— Orb")
        ->and($replies->first()[0]['From'])->toBe('+15559999');
});

it('texts no link code from the platform\'s shared number on a plan without texting Orb', function (): void {
    config()->set('channels.sms.platform', [...config()->array('channels.sms.platform'), 'account_sid' => 'AC'.str_repeat('b', 32), 'auth_token' => str_repeat('p', 32), 'phone_number' => '+15559999']);
    $other = Workspace::factory()->create();
    Passport::actingAs($other->owner);

    $this->postJson("/api/v1/workspaces/{$other->id}/channels/phone-link", ['phone' => '+15550777'])
        ->assertUnprocessable()
        ->assertJsonPath('message', fn (string $message): bool => str_contains($message, 'plan'));
    expect(textsSent())->toBe([])->and(ChannelAccount::query()->where('workspace_id', $other->id)->exists())->toBeFalse();
});

it('answers !help and !link, and stops Orb\'s running reply on !stop', function (): void {
    textOrb($this, '!help', 'SM1');
    textOrb($this, '!stop', 'SM2');
    textOrb($this, '/link', 'SM3');
    expect(textsSent()[0])->toContain('!stop')
        ->and(textsSent()[1])->toBe('Nothing is running right now.')
        ->and(textsSent()[2])->toBe('Your account is already linked here.');

    $session = Session::query()->create(['workspace_id' => $this->workspace->id, 'user_id' => $this->workspace->owner_id, 'host' => 'orb']);
    Thread::query()->create(['workspace_id' => $this->workspace->id, 'user_id' => $this->workspace->owner_id, 'kind' => 'main', 'runtime_session_id' => $session->id]);
    $turn = $session->turns()->create(['user_message_id' => $session->messages()->create(['role' => 'user', 'content' => 'x'])->id, 'status' => TurnStatus::Running]);

    textOrb($this, '!STOP', 'SM4');
    expect(textsSent()[3])->toBe('Stopped.')->and($turn->refresh()->cancel_requested_at)->not->toBeNull();
});

it('resumes a multipart text at the part that failed, so a retry does not resend the ones Twilio took', function (): void {
    $conversation = ChannelConversation::query()->create(['workspace_id' => $this->workspace->id, 'account_id' => $this->account->id, 'thread_key' => '+15550123', 'context' => ['to' => '+15550123']]);
    $message = ChannelMessage::query()->create(['account_id' => $this->account->id, 'conversation_id' => $conversation->id, 'direction' => 'out', 'idempotency_key' => 'k1', 'status' => 'queued', 'text' => 'long', 'payload' => ['text' => str_repeat('All about your week. ', 120)]]);
    Http::swap(new HttpFactory);
    Http::fake(['api.twilio.com/*' => Http::sequence()->push(['sid' => 'SM1'])->push(['message' => 'Queue is full'], 400)->push(['sid' => 'SM2'])]);

    expect(fn () => new SendChannelMessageJob($message->id)->handle(resolve(ChannelManager::class)))->toThrow(RuntimeException::class);
    new SendChannelMessageJob($message->id)->handle(resolve(ChannelManager::class));

    $texts = textsSent();
    expect($texts)->toHaveCount(3)
        ->and($texts[0])->toEndWith('(1/2)')
        ->and($texts[1])->toEndWith('(2/2)')
        ->and($texts[2])->toBe($texts[1])
        ->and($message->refresh()->status)->toBe(ChannelMessageStatus::Sent)
        ->and($message->external_message_id)->toBe('SM2')
        ->and($message->payload['sent_parts'])->toBe(['SM1', 'SM2']);
});
