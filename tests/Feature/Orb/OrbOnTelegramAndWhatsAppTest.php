<?php

declare(strict_types=1);

use App\Ai\Agents\Runtime\RuntimeAgent;
use App\Contracts\Runtime\ToolSource;
use App\Enums\Approvals\ApprovalStatus;
use App\Enums\Channels\ChannelMessageStatus;
use App\Models\Ai\ModelCatalog;
use App\Models\Approvals\Approval;
use App\Models\Channels\ChannelAccount;
use App\Models\Channels\ChannelMessage;
use App\Models\Runtime\Turn;
use App\Models\Workspaces\Workspace;
use App\Services\Channels\ChannelLinkCodes;
use App\Services\Runtime\Tools\ToolRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Ai\Responses\Data\ToolCall;
use Laravel\Passport\Passport;
use Tests\Fakes\FakeActionTool;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Http::preventStrayRequests();
    config()->set('ai.providers.anthropic', ['driver' => 'anthropic', 'key' => 'platform-anthropic']);
    config()->set('ai.pricing.price_enforcement', 'off');
    $model = ModelCatalog::query()->create(['slug' => 'personal-assistant', 'display_name' => 'Orb', 'brand' => 'anthropic', 'is_active' => true, 'is_internal' => true]);
    $model->routes()->create(['execution_provider' => 'anthropic', 'execution_model_id' => 'claude-x', 'priority' => 0, 'is_enabled' => true]);
    FakeActionTool::$ran = [];
    resolve(ToolRegistry::class)->register(new class implements ToolSource
    {
        public function tools(Turn $turn): array
        {
            return [new FakeActionTool('send_note')];
        }
    });
    Http::fake([
        'api.telegram.org/*/getMe' => Http::response(['ok' => true, 'result' => ['id' => 777, 'username' => 'orb_bot']]),
        'api.telegram.org/*/sendMessage' => Http::response(['ok' => true, 'result' => ['message_id' => 55]]),
        'api.telegram.org/*' => Http::response(['ok' => true, 'result' => true]),
        'graph.facebook.com/v21.0/1234567?fields=*' => Http::response(['verified_name' => 'Acme', 'display_phone_number' => '+1 555 0100']),
        'graph.facebook.com/v21.0/1234567/messages' => Http::response(['messages' => [['id' => 'wamid.out']]]),
    ]);
});

/** Send Orb a text or a button press the way the service would. */
function writeToOrb(object $test, ChannelAccount $account, int $id, string $text, ?string $button = null): void
{
    $url = route('hooks.channels', ['account' => $account->id, 'secret' => $account->webhook_secret]);

    if ($account->kind->value === 'telegram') {
        $from = ['id' => 9, 'first_name' => 'Sam'];
        $update = $button === null
            ? ['message' => ['message_id' => $id, 'from' => $from, 'chat' => ['id' => 9, 'type' => 'private'], 'text' => $text]]
            : ['callback_query' => ['id' => "cb{$id}", 'from' => $from, 'message' => ['chat' => ['id' => 9]], 'data' => $button]];
        $test->postJson($url, ['update_id' => $id, ...$update], ['X-Telegram-Bot-Api-Secret-Token' => $account->webhook_secret])->assertOk();

        return;
    }

    $message = $button === null ? ['type' => 'text', 'text' => ['body' => $text]] : ['type' => 'interactive', 'interactive' => ['type' => 'button_reply', 'button_reply' => ['id' => $button, 'title' => 'Allow once']]];
    $body = (string) json_encode(['entry' => [['changes' => [['value' => ['metadata' => ['phone_number_id' => '1234567'], 'messages' => [['id' => "wamid.{$id}", 'from' => '15550001', ...$message]]]]]]]]);
    $test->call('POST', $url, [], [], [], ['HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, str_repeat('s', 32)), 'CONTENT_TYPE' => 'application/json'], $body)->assertOk();
}

it('links a member on the free plan, answers them there, and takes their decision by button', function (string $kind, array $credentials): void {
    syncSetup('plans');
    $workspace = Workspace::factory()->create();
    Passport::actingAs($workspace->owner);
    expect($workspace->currentPlan()?->slug)->toBe('free');
    $account = ChannelAccount::query()->findOrFail($this->postJson("/api/v1/workspaces/{$workspace->id}/channels/accounts", ['kind' => $kind, 'destination' => 'orb', 'credentials' => $credentials])->assertCreated()->json('data.account.id'));
    $sent = fn (): string => Http::recorded()->map(fn (array $pair): string => (string) json_encode($pair[0]->data(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE))->implode("\n");
    RuntimeAgent::fake([new ToolCall('call_1', 'send_note', ['to' => 'sam@acme.com']), 'Waiting on you.', 'The note is sent.']);

    writeToOrb($this, $account, 1, 'Hello');
    expect($sent())->toContain('Link your account first')->and(Turn::query()->count())->toBe(0);

    writeToOrb($this, $account, 2, 'link '.resolve(ChannelLinkCodes::class)->issue($workspace, $workspace->owner));
    writeToOrb($this, $account, 3, 'Send Sam the note');

    $approval = Approval::query()->sole();
    expect($sent())->toContain('Linked to')->toContain('Waiting on you.')->toContain("orb:allow:{$approval->id}")
        ->and(FakeActionTool::$ran)->toBe([]);

    writeToOrb($this, $account, 4, '', "orb:allow:{$approval->id}");

    expect($approval->refresh()->status)->toBe(ApprovalStatus::Approved)
        ->and($approval->getAttribute('decision_channel'))->toBe($kind)
        ->and(FakeActionTool::$ran)->toBe(['send_note'])
        ->and($sent())->toContain('The note is sent.');
})->with([
    'telegram' => ['telegram', ['token' => '123456:'.str_repeat('A', 35)]],
    'whatsapp' => ['whatsapp', ['phone_number_id' => '1234567', 'access_token' => str_repeat('t', 30), 'app_secret' => str_repeat('s', 32)]],
]);

it('shows typing and 👀 on Telegram, then posts the files Orb made in a turn after its reply', function (): void {
    Storage::fake('local');
    config()->set('artifacts.disk', 'local');
    $workspace = Workspace::factory()->create();
    Passport::actingAs($workspace->owner);
    $telegram = ChannelAccount::query()->findOrFail($this->postJson("/api/v1/workspaces/{$workspace->id}/channels/accounts", ['kind' => 'telegram', 'destination' => 'orb', 'credentials' => ['token' => '123456:'.str_repeat('A', 35)]])->assertCreated()->json('data.account.id'));
    writeToOrb($this, $telegram, 1, 'link '.resolve(ChannelLinkCodes::class)->issue($workspace, $workspace->owner));
    RuntimeAgent::fake([new ToolCall('f1', 'create_file', ['filename' => 'report.md', 'content' => '# Report']), 'Here is your report.']);

    writeToOrb($this, $telegram, 2, 'Write me a report');

    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/sendDocument'));
    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/sendChatAction') && $request['action'] === 'typing');
    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/setMessageReaction') && $request['message_id'] === 2);
    expect(ChannelMessage::query()->where('payload->artifact_id', '!=', null)->sole()->status)->toBe(ChannelMessageStatus::Sent);
});
