<?php

declare(strict_types=1);

use App\Ai\Agents\Runtime\RuntimeAgent;
use App\Models\Ai\ModelCatalog;
use App\Models\Billing\Plan;
use App\Models\Channels\ChannelAccount;
use App\Models\Channels\ChannelIdentity;
use App\Models\Workspaces\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;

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
