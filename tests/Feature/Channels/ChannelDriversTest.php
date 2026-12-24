<?php

declare(strict_types=1);

use App\Data\Channels\Button;
use App\Data\Channels\OutgoingMessage;
use App\Enums\Channels\ChannelMessageStatus;
use App\Enums\Workspaces\Role;
use App\Models\Auth\User;
use App\Models\Channels\ChannelAccount;
use App\Models\Channels\ChannelConversation;
use App\Models\Channels\ChannelMessage;
use App\Models\Workspaces\Workspace;
use App\Services\Channels\ChannelDestinations;
use App\Services\Channels\ChannelOutbox;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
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

it('connects a Telegram bot, reads private messages, mentions in groups and button presses, and replies with buttons', function (): void {
    $token = '123456:'.str_repeat('A', 35);
    Http::fake([
        "api.telegram.org/bot{$token}/getMe" => Http::response(['ok' => true, 'result' => ['id' => 777, 'username' => 'helper_bot']]),
        "api.telegram.org/bot{$token}/setWebhook" => Http::response(['ok' => true, 'result' => true]),
        "api.telegram.org/bot{$token}/setMy*" => Http::response(['ok' => true, 'result' => true]),
        "api.telegram.org/bot{$token}/answerCallbackQuery" => Http::response(['ok' => true, 'result' => true]),
        "api.telegram.org/bot{$token}/sendMessage" => Http::response(['ok' => true, 'result' => ['message_id' => 55]]),
    ]);

    $this->postJson("{$this->base}/accounts", ['kind' => 'telegram', 'credentials' => ['token' => 'nope']])->assertJsonValidationErrors('credentials.token');
    $id = $this->postJson("{$this->base}/accounts", ['kind' => 'telegram', 'credentials' => ['token' => $token], 'destination' => 'fake_destination'])->assertCreated()
        ->assertJsonPath('data.account.name', '@helper_bot')->assertJsonPath('data.account.external_id', '777')->assertJsonPath('data.setup', null)->json('data.account.id');
    $account = ChannelAccount::query()->findOrFail($id);
    Http::assertSent(fn (HttpRequest $request): bool => str_ends_with($request->url(), '/setWebhook') && $request['secret_token'] === $account->webhook_secret);

    $url = route('hooks.channels', ['account' => $account->id, 'secret' => $account->webhook_secret]);
    $headers = ['X-Telegram-Bot-Api-Secret-Token' => $account->webhook_secret];
    $update = fn (int $id, string $type, string $text): array => ['update_id' => $id, 'message' => ['message_id' => $id, 'from' => ['id' => 9, 'first_name' => 'Sam'], 'chat' => ['id' => $type === 'private' ? 9 : -100, 'type' => $type], 'text' => $text]];

    $this->postJson($url, $update(1, 'private', 'hi'))->assertUnauthorized();
    $this->postJson($url, $update(1, 'private', 'hi'), $headers)->assertOk();
    $this->postJson($url, $update(2, 'group', 'chatting among ourselves'), $headers)->assertOk();
    $this->postJson($url, $update(3, 'group', '@helper_bot what time is it?'), $headers)->assertOk();
    $this->postJson($url, ['update_id' => 4, 'callback_query' => ['id' => 'cb1', 'from' => ['id' => 9, 'first_name' => 'Sam'], 'message' => ['chat' => ['id' => 9]], 'data' => 'approve:1']], $headers)->assertOk();

    $this->patchJson("{$this->base}/accounts/{$account->id}", ['answers_groups' => false])->assertOk()->assertJsonPath('data.account.answers_groups', false);
    $this->postJson($url, $update(5, 'group', '@helper_bot are you there?'), $headers)->assertOk();
    $this->patchJson("{$this->base}/accounts/{$account->id}", ['template_name' => 'x'])->assertJsonValidationErrors('template_name');

    expect(array_column($this->destination->received, 'text'))->toBe(['hi', 'what time is it?', ''])
        ->and(ChannelMessage::query()->where('payload->button_id', 'approve:1')->exists())->toBeTrue()
        ->and(ChannelConversation::query()->count())->toBe(2);
    Http::assertSent(fn (HttpRequest $request): bool => str_ends_with($request->url(), '/answerCallbackQuery') && $request['callback_query_id'] === 'cb1');

    $private = ChannelConversation::query()->where('thread_key', '9')->sole();
    $sent = resolve(ChannelOutbox::class)->send($private, new OutgoingMessage('Approve?', [new Button('approve:1', 'Approve')]));

    expect($sent->refresh()->status)->toBe(ChannelMessageStatus::Sent)->and($sent->external_message_id)->toBe('55');
    Http::assertSent(fn (HttpRequest $request): bool => str_ends_with($request->url(), '/sendMessage') && $request['chat_id'] === '9' && $request['reply_markup']['inline_keyboard'][0][0]['callback_data'] === 'approve:1');
});

it('connects a WhatsApp number with setup details, verifies Meta, reads signed messages, and falls back to the template outside the window', function (): void {
    $sends = 0;
    Http::fake([
        'graph.facebook.com/v21.0/1234567?fields=*' => Http::response(['verified_name' => 'Acme', 'display_phone_number' => '+1 555 0100']),
        'graph.facebook.com/v21.0/1234567/messages' => function (HttpRequest $request) use (&$sends): PromiseInterface {
            return match (true) {
                ($request['status'] ?? null) === 'read' => Http::response(['success' => true]),
                ++$sends === 1 => Http::response(['messages' => [['id' => 'wamid.1']]]),
                $sends === 2 => Http::response(['error' => ['code' => 131047, 'message' => 'Re-engagement message']], 400),
                default => Http::response(['messages' => [['id' => 'wamid.2']]]),
            };
        },
    ]);

    $response = $this->postJson("{$this->base}/accounts", ['kind' => 'whatsapp', 'destination' => 'fake_destination', 'credentials' => [
        'phone_number_id' => '1234567', 'access_token' => str_repeat('t', 30), 'app_secret' => str_repeat('s', 32), 'template_name' => 'follow_up',
    ]])->assertCreated()->assertJsonPath('data.account.name', 'Acme +1 555 0100');

    $account = ChannelAccount::query()->sole();
    $url = route('hooks.channels', ['account' => $account->id, 'secret' => $account->webhook_secret]);
    expect($response->json('data.setup'))->toBe(['webhook_url' => $url, 'verify_token' => $account->webhook_secret]);

    $this->get("{$url}?hub_mode=subscribe&hub_verify_token={$account->webhook_secret}&hub_challenge=4242")->assertOk()->assertSee('4242');
    $this->get("{$url}?hub_mode=subscribe&hub_verify_token=wrong&hub_challenge=4242")->assertForbidden();

    $payload = json_encode(['entry' => [['changes' => [['value' => [
        'metadata' => ['phone_number_id' => '1234567'],
        'contacts' => [['wa_id' => '15550001', 'profile' => ['name' => 'Sam']]],
        'messages' => [
            ['id' => 'wamid.in1', 'from' => '15550001', 'type' => 'text', 'text' => ['body' => 'Where is my order?']],
            ['id' => 'wamid.in2', 'from' => '15550001', 'type' => 'interactive', 'interactive' => ['type' => 'button_reply', 'button_reply' => ['id' => 'yes', 'title' => 'Yes']]],
            ['id' => 'wamid.in3', 'from' => '15550001', 'type' => 'sticker'],
        ],
    ]]]]]]);
    $signed = ['X-Hub-Signature-256' => 'sha256='.hash_hmac('sha256', $payload, str_repeat('s', 32)), 'Content-Type' => 'application/json'];

    $this->call('POST', $url, [], [], [], ['HTTP_X_HUB_SIGNATURE_256' => 'sha256=forged', 'CONTENT_TYPE' => 'application/json'], $payload)->assertUnauthorized();
    $this->call('POST', $url, [], [], [], ['HTTP_X_HUB_SIGNATURE_256' => $signed['X-Hub-Signature-256'], 'CONTENT_TYPE' => 'application/json'], $payload)->assertOk();

    $conversation = ChannelConversation::query()->sole();
    expect(array_column($this->destination->received, 'text'))->toBe(['Where is my order?', 'Yes'])
        ->and($conversation->identity->phone)->toBe('+15550001')
        ->and($conversation->identity->display_name)->toBe('Sam');

    Http::assertSent(fn (HttpRequest $request): bool => ($request['status'] ?? null) === 'read' && $request['message_id'] === 'wamid.in1' && $request['typing_indicator'] === ['type' => 'text']);

    $outbox = resolve(ChannelOutbox::class);
    $outbox->send($conversation, new OutgoingMessage('Shipped. Need anything else?', [new Button('more', 'Yes'), new Button('done', 'No')]));
    $late = $outbox->send($conversation, new OutgoingMessage("Your order\nhas arrived."));

    expect($late->refresh()->external_message_id)->toBe('wamid.2');
    Http::assertSent(fn (HttpRequest $request): bool => ($request['type'] ?? null) === 'interactive' && $request['interactive']['action']['buttons'][1]['reply']['id'] === 'done');
    Http::assertSent(fn (HttpRequest $request): bool => ($request['type'] ?? null) === 'template' && $request['template']['name'] === 'follow_up' && $request['template']['components'][0]['parameters'][0]['text'] === 'Your order has arrived.');
});

it('changes a WhatsApp number\'s reply template without reconnecting, and keeps its other settings', function (): void {
    Http::fake(['graph.facebook.com/v21.0/1234567?fields=*' => Http::response(['verified_name' => 'Acme', 'display_phone_number' => '+1 555 0100'])]);
    $id = $this->postJson("{$this->base}/accounts", ['kind' => 'whatsapp', 'destination' => 'fake_destination', 'credentials' => [
        'phone_number_id' => '1234567', 'access_token' => str_repeat('t', 30), 'app_secret' => str_repeat('s', 32),
    ]])->assertCreated()->json('data.account.id');

    $this->patchJson("{$this->base}/accounts/{$id}", ['template_name' => 'Bad Name'])->assertUnprocessable();
    $this->patchJson("{$this->base}/accounts/{$id}", ['template_name' => 'order_update', 'template_language' => 'en_US'])->assertOk()->assertJsonPath('data.account.template_name', 'order_update')->assertJsonPath('data.account.template_language', 'en_US');

    $account = ChannelAccount::query()->sole();
    expect($account->credential('template_name'))->toBe('order_update')->and($account->credential('template_language'))->toBe('en_US')->and($account->credential('access_token'))->toBe(str_repeat('t', 30));

    $this->patchJson("{$this->base}/accounts/{$id}", ['template_name' => null])->assertOk();
    expect($account->refresh()->credential('template_name'))->toBeNull();
});

it('shows the webhook details of an account again to those who manage channels, and none where they are not pasted by hand', function (): void {
    $account = fn (string $kind, array $settings = []): ChannelAccount => ChannelAccount::query()->create(['workspace_id' => $this->workspace->id, 'kind' => $kind, 'name' => $kind, 'external_id' => $kind.count($settings), 'webhook_secret' => str_repeat('a', 64), 'settings' => $settings]);
    $whatsapp = $account('whatsapp');

    $this->getJson("{$this->base}/accounts/{$whatsapp->id}/setup")->assertOk()
        ->assertJsonPath('data.setup', ['webhook_url' => route('hooks.channels', ['account' => $whatsapp->id, 'secret' => $whatsapp->webhook_secret]), 'verify_token' => $whatsapp->webhook_secret]);
    $this->getJson("{$this->base}/accounts/{$account('telegram')->id}/setup")->assertOk()->assertJsonPath('data.setup', null);
    $this->getJson("{$this->base}/accounts/{$account('slack', ['platform' => true])->id}/setup")->assertOk()->assertJsonPath('data.setup', null);

    $foreign = ChannelAccount::query()->create(['workspace_id' => Workspace::factory()->create()->id, 'kind' => 'whatsapp', 'name' => 'Theirs', 'external_id' => 'theirs', 'webhook_secret' => str_repeat('b', 64)]);
    $this->getJson("{$this->base}/accounts/{$foreign->id}/setup")->assertNotFound();

    $member = User::factory()->create();
    $this->workspace->members()->create(['user_id' => $member->id, 'role' => Role::Member, 'joined_at' => now()]);
    Passport::actingAs($member);
    $this->getJson("{$this->base}/accounts/{$whatsapp->id}/setup")->assertForbidden();
    $this->putJson("{$this->base}/accounts/{$whatsapp->id}/credentials", ['credentials' => ['access_token' => str_repeat('n', 30)]])->assertForbidden();
});

it('replaces the keys of a connected account once its service accepts them, keeping its conversations', function (): void {
    Http::fake(['graph.facebook.com/v21.0/1234567?fields=*' => fn (HttpRequest $request): PromiseInterface => $request->hasHeader('Authorization', 'Bearer '.str_repeat('n', 30)) ? Http::response(['verified_name' => 'Acme']) : Http::response(['error' => ['message' => 'Session has expired']], 401)]);
    $keys = ['phone_number_id' => '1234567', 'access_token' => str_repeat('t', 30), 'app_secret' => str_repeat('s', 32), 'template_name' => 'follow_up'];
    $account = ChannelAccount::query()->create(['workspace_id' => $this->workspace->id, 'kind' => 'whatsapp', 'name' => 'Support', 'external_id' => '1234567', 'webhook_secret' => str_repeat('a', 64), 'credentials' => $keys]);
    ChannelConversation::query()->create(['workspace_id' => $this->workspace->id, 'account_id' => $account->id, 'thread_key' => '15550001']);
    $url = "{$this->base}/accounts/{$account->id}/credentials";

    $this->putJson($url, ['credentials' => ['access_token' => 'short']])->assertJsonValidationErrors('credentials.access_token');
    $this->putJson($url, ['credentials' => ['access_token' => str_repeat('x', 30)]])->assertUnprocessable()->assertJsonPath('message', 'Meta refused the phone number id or access token.');
    $this->putJson($url, ['credentials' => ['phone_number_id' => '7654321', 'access_token' => str_repeat('n', 30)]])->assertUnprocessable();
    expect($account->refresh()->credentials)->toBe($keys);

    $this->putJson($url, ['credentials' => ['access_token' => str_repeat('n', 30)]])->assertOk()->assertJsonPath('data.account.name', 'Support')->assertJsonMissingPath('data.account.credentials');
    expect($account->refresh()->credentials)->toBe([...$keys, 'access_token' => str_repeat('n', 30)])
        ->and($account->conversations()->count())->toBe(1);
});

it('never points another Telegram bot here when replacing a token, and keeps waiting messages', function (): void {
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => true])]);
    $account = ChannelAccount::query()->create(['workspace_id' => $this->workspace->id, 'kind' => 'telegram', 'name' => '@helper_bot', 'external_id' => '777', 'webhook_secret' => str_repeat('a', 64), 'credentials' => ['token' => '777:'.str_repeat('A', 35)]]);

    $this->putJson("{$this->base}/accounts/{$account->id}/credentials", ['credentials' => ['token' => '888:'.str_repeat('B', 35)]])->assertUnprocessable()
        ->assertJsonPath('message', 'Those keys are for another Telegram account. Connect it as a new one instead.');
    Http::assertNothingSent();

    $this->putJson("{$this->base}/accounts/{$account->id}/credentials", ['credentials' => ['token' => '777:'.str_repeat('B', 35)]])->assertOk();
    expect($account->refresh()->credential('token'))->toBe('777:'.str_repeat('B', 35));
    Http::assertSent(fn (HttpRequest $request): bool => str_ends_with($request->url(), '/setWebhook') && $request['drop_pending_updates'] === false && $request['secret_token'] === $account->webhook_secret);
});

it('answers a reply to the bot in a group, and hands over the message someone replied to', function (): void {
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => true])]);
    $account = ChannelAccount::query()->create(['workspace_id' => $this->workspace->id, 'kind' => 'telegram', 'name' => '@helper_bot', 'external_id' => '777', 'webhook_secret' => str_repeat('a', 64), 'credentials' => ['token' => 'bot-token'], 'settings' => ['username' => 'helper_bot'], 'destination' => 'fake_destination']);
    $url = route('hooks.channels', ['account' => $account->id, 'secret' => $account->webhook_secret]);
    $headers = ['X-Telegram-Bot-Api-Secret-Token' => $account->webhook_secret];
    $update = fn (int $id, string $text, array $repliedTo): array => ['update_id' => $id, 'message' => ['message_id' => $id, 'from' => ['id' => 9, 'first_name' => 'Sam'], 'chat' => ['id' => -100, 'type' => 'group'], 'text' => $text, 'reply_to_message' => $repliedTo]];

    $this->postJson($url, $update(1, 'and tomorrow?', ['message_id' => 50, 'from' => ['id' => 777, 'is_bot' => true, 'username' => 'helper_bot'], 'text' => 'Sunny today.']), $headers)->assertOk();
    $this->postJson($url, $update(2, 'thanks', ['message_id' => 51, 'from' => ['id' => 8, 'first_name' => 'Alex'], 'text' => 'Ship it?']), $headers)->assertOk();
    $this->postJson($url, $update(3, '@helper_bot is this right?', ['message_id' => 52, 'from' => ['id' => 8, 'first_name' => 'Alex'], 'text' => 'Revenue is up 4%.']), $headers)->assertOk();

    expect(array_column($this->destination->received, 'text'))->toBe(['and tomorrow?', "(Replying to Alex: \"Revenue is up 4%.\")\n\nis this right?"]);
});

it('offers the groups and channels a Telegram bot is added to for posting, until it is taken out', function (): void {
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => true])]);
    $account = ChannelAccount::query()->create(['workspace_id' => $this->workspace->id, 'kind' => 'telegram', 'name' => '@helper_bot', 'external_id' => '777', 'webhook_secret' => str_repeat('a', 64), 'credentials' => ['token' => 'bot-token'], 'settings' => ['username' => 'helper_bot'], 'destination' => 'fake_destination']);
    $url = route('hooks.channels', ['account' => $account->id, 'secret' => $account->webhook_secret]);
    $headers = ['X-Telegram-Bot-Api-Secret-Token' => $account->webhook_secret];
    $change = fn (int $id, int $chat, string $type, string $title, string $status) => $this->postJson($url, ['update_id' => $id, 'my_chat_member' => ['chat' => ['id' => $chat, 'type' => $type, 'title' => $title], 'from' => ['id' => 9], 'new_chat_member' => ['status' => $status]]], $headers)->assertOk();
    $names = fn (): array => array_column($this->getJson("{$this->base}/accounts/{$account->id}/places")->assertOk()->json('data.places'), 'type', 'name');

    expect($names())->toBe([]);
    $change(1, -100, 'supergroup', 'Ops', 'member');
    $change(2, -200, 'channel', 'News', 'administrator');
    $change(3, 9, 'private', 'Sam', 'member');
    expect($names())->toBe(['Ops' => 'group', 'News' => 'channel']);

    $this->postJson($url, ['update_id' => 4, 'message' => ['message_id' => 4, 'from' => ['id' => 9, 'first_name' => 'Sam'], 'chat' => ['id' => -100, 'type' => 'supergroup', 'title' => 'Ops'], 'text' => '@helper_bot hi']], $headers)->assertOk();
    $change(5, -100, 'supergroup', 'Ops', 'kicked');

    expect($names())->toBe(['News' => 'channel'])
        ->and(array_column($this->destination->received, 'text'))->toBe(['hi'])
        ->and($account->refresh()->settings['username'])->toBe('helper_bot');
});

it('points every Telegram bot at the current address without dropping waiting messages, and lists accounts to paste again', function (): void {
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => true])]);
    $workspace = Workspace::factory()->create();
    $bot = ChannelAccount::query()->create(['workspace_id' => $workspace->id, 'kind' => 'telegram', 'name' => '@shop_bot', 'external_id' => '1', 'webhook_secret' => str_repeat('a', 64), 'credentials' => ['token' => 'bot-token']]);
    $number = ChannelAccount::query()->create(['workspace_id' => $workspace->id, 'kind' => 'whatsapp', 'name' => 'Shop line', 'external_id' => '2', 'webhook_secret' => str_repeat('b', 64), 'credentials' => ['token' => 'wa']]);

    $this->artisan('channels:telegram-refresh')
        ->expectsOutputToContain('Pointed 1 Telegram bots')
        ->expectsOutputToContain('whatsapp · Shop line: '.route('hooks.channels', ['account' => $number->id, 'secret' => $number->webhook_secret]))
        ->assertSuccessful();

    Http::assertSent(fn (HttpRequest $request): bool => str_ends_with($request->url(), '/botbot-token/setWebhook') && $request['url'] === route('hooks.channels', ['account' => $bot->id, 'secret' => $bot->webhook_secret]) && $request['drop_pending_updates'] === false && in_array('my_chat_member', $request['allowed_updates'], true));
    Http::assertSent(fn (HttpRequest $request): bool => str_ends_with($request->url(), '/botbot-token/setMyCommands') && in_array('stop', array_column($request['commands'], 'command'), true));
    Http::assertSent(fn (HttpRequest $request): bool => str_ends_with($request->url(), '/botbot-token/setMyDescription'));
});

it('reports a half set up channel and fails, and passes once it is complete or off', function (): void {
    config()->set('channels.teams', ['app_id' => 'app', 'app_password' => '']);
    $this->artisan('channels:doctor')->expectsOutputToContain('Microsoft Teams: missing app_password')->assertFailed();

    config()->set('channels.teams', ['app_id' => 'app', 'app_password' => 'secret']);
    $this->artisan('channels:doctor')->expectsOutputToContain('✓ Microsoft Teams')->expectsOutputToContain('Messaging endpoint: '.route('hooks.channels.platform', ['kind' => 'teams']))->assertSuccessful();
});

it('sends a WhatsApp reply straight through the template once the 24-hour window has closed', function (): void {
    Http::fake(['graph.facebook.com/v21.0/1234567/messages' => Http::response(['messages' => [['id' => 'wamid.1']]])]);
    $account = ChannelAccount::query()->create(['workspace_id' => $this->workspace->id, 'kind' => 'whatsapp', 'name' => 'Acme', 'external_id' => '1234567', 'webhook_secret' => str_repeat('a', 64), 'credentials' => ['phone_number_id' => '1234567', 'access_token' => str_repeat('t', 30), 'template_name' => 'follow_up']]);
    $conversation = ChannelConversation::query()->create(['workspace_id' => $this->workspace->id, 'account_id' => $account->id, 'thread_key' => '15550001', 'context' => ['wa_id' => '15550001'], 'last_inbound_at' => now()->subDays(2)]);

    resolve(ChannelOutbox::class)->send($conversation, new OutgoingMessage('Your order has arrived.'));

    Http::assertSentCount(1);
    Http::assertSent(fn (HttpRequest $request): bool => ($request['type'] ?? null) === 'template' && $request['template']['name'] === 'follow_up');
});
