<?php

declare(strict_types=1);

use App\Ai\Agents\Orb\InboxClassifierAgent;
use App\Ai\Agents\Orb\ReplyDrafterAgent;
use App\Ai\Agents\Runtime\RuntimeAgent;
use App\Data\Orb\MailMessage;
use App\Enums\Integrations\ConnectorCredentialScope;
use App\Models\Ai\ModelCatalog;
use App\Models\Auth\User;
use App\Models\Billing\Plan;
use App\Models\Integrations\Connector;
use App\Models\Integrations\ConnectorCredential;
use App\Models\Orb\Inbox;
use App\Models\Orb\InboxMessage;
use App\Models\Orb\MeetingPrep;
use App\Models\Orb\Task;
use App\Models\Runtime\Turn;
use App\Models\Workspaces\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Laravel\Ai\Prompts\AgentPrompt;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Http::preventStrayRequests();
    config()->set('ai.providers.anthropic', ['driver' => 'anthropic', 'key' => 'platform-anthropic']);
    config()->set('ai.pricing.price_enforcement', 'off');
    $model = ModelCatalog::query()->create(['slug' => 'personal-assistant', 'display_name' => 'Default', 'brand' => 'anthropic', 'is_active' => true, 'is_internal' => true]);
    $model->routes()->create(['execution_provider' => 'anthropic', 'execution_model_id' => 'claude-x', 'priority' => 0, 'is_enabled' => true]);
    syncSetup('connectors');
    Plan::factory()->create(['slug' => 'free', 'is_active' => true, 'features' => ['smart_inbox' => true]]);
    $this->workspace = Workspace::factory()->create();
    $this->workspace->owner->forceFill(['email' => 'me@acme.test'])->save();
    $this->orb = "/api/v1/workspaces/{$this->workspace->id}/orb";
    Passport::actingAs($this->workspace->owner);
    $this->connect = fn (string $app, ConnectorCredentialScope $scope = ConnectorCredentialScope::Personal, ?string $by = null): ConnectorCredential => ConnectorCredential::query()->create(['workspace_id' => $this->workspace->id, 'connector_id' => Connector::query()->where('key', $app)->sole()->id, 'created_by' => $by ?? $this->workspace->owner_id, 'scope' => $scope, 'name' => $app, 'data' => ['access_token' => 'tok'], 'expires_at' => now()->addHour()]);
});

/** Fake a Gmail mailbox with one new email in it. */
function gmailWith(array $headers, string $body, bool $knowsSender = true): void
{
    Http::fake(function (HttpRequest $request) use ($headers, $body, $knowsSender) {
        $path = str_replace('/gmail/v1/users/me', '', (string) parse_url($request->url(), PHP_URL_PATH));
        $encoded = rtrim(strtr(base64_encode($body), '+/', '-_'), '=');
        $sent = str_contains(urldecode($request->url()), 'in:sent');

        return match (true) {
            $path === '/profile' => Http::response(['emailAddress' => 'me@acme.test']),
            $path === '/labels' && $request->method() === 'GET' => Http::response(['labels' => [['id' => 'Label_9', 'name' => 'needs reply']]]),
            $path === '/labels' => Http::response(['id' => 'Label_'.hash('crc32b', (string) $request['name'])]),
            $path === '/messages' && $sent => Http::response(['messages' => $knowsSender ? [['id' => 's1']] : []]),
            $path === '/messages' => Http::response(['messages' => [['id' => 'm1']]]),
            $path === '/messages/m1/modify', $path === '/drafts' => Http::response(['id' => 'd1']),
            default => Http::response(['id' => basename($path), 'threadId' => 't1', 'internalDate' => (string) now()->addMinute()->getTimestampMs(), 'labelIds' => ['INBOX'], 'payload' => ['mimeType' => 'text/plain', 'body' => ['data' => $encoded], 'headers' => array_map(fn (string $name, string $value): array => ['name' => $name, 'value' => $value], array_keys($headers), $headers)]]),
        };
    });
}

it('sorts new mail once it is switched on: labels it, and drafts a reply without ever sending', function (): void {
    gmailWith(['From' => 'Sam <sam@client.test>', 'To' => '"Me, Myself" <me@acme.test>, Ana <ana@client.test>', 'Subject' => 'Quote?', 'Message-ID' => '<a@b>'], 'Can you send the quote by Friday?');
    InboxClassifierAgent::fake([['labels' => [['name' => 'Needs reply', 'confidence' => 0.9], ['name' => 'Low priority', 'confidence' => 0.2], ['name' => 'Made up', 'confidence' => 1]], 'needs_reply' => true]]);
    ReplyDrafterAgent::fake([['should_reply' => true, 'confident' => true, 'body' => 'Yes, by Friday.']]);

    $this->getJson("{$this->orb}/inbox")->assertOk()->assertJsonPath('data.inbox.enabled', false)->assertJsonCount(5, 'data.inbox.labels');
    $this->patchJson("{$this->orb}/inbox", ['enabled' => true])->assertUnprocessable();
    ($this->connect)('gmail', ConnectorCredentialScope::Team);
    ($this->connect)('gmail');

    $this->patchJson("{$this->orb}/inbox", ['enabled' => true])->assertOk()->assertJsonPath('data.inbox.recent.0.labels', ['Needs reply'])->assertJsonPath('data.inbox.recent.0.snippet', 'Can you send the quote by Friday?')->assertJsonPath('data.inbox.recent.0.reply_status', 'drafted')->assertJsonPath('data.inbox.recent.0.archived', false);

    Http::assertSent(fn (HttpRequest $request): bool => str_ends_with($request->url(), '/messages/m1/modify') && $request['addLabelIds'] === ['Label_9'] && $request['removeLabelIds'] === []);
    Http::assertSent(function (HttpRequest $request): bool {
        $raw = base64_decode(strtr((string) data_get($request->data(), 'message.raw'), '-_', '+/'), true);

        return str_ends_with($request->url(), '/drafts') && str_contains((string) $raw, 'To: Sam <sam@client.test>') && str_contains((string) $raw, 'Cc: Ana <ana@client.test>') && str_contains((string) $raw, 'Yes, by Friday.');
    });
    Http::assertNotSent(fn (HttpRequest $request): bool => str_contains($request->url(), '/send'));

    $this->artisan('orb:sort-inboxes')->assertSuccessful();
    expect(InboxMessage::query()->count())->toBe(1);
});

it('archives only mail whose every label says so, and drafts nothing for strangers or mailers', function (): void {
    gmailWith(['From' => 'News <news@shop.test>', 'To' => 'me@acme.test', 'Subject' => 'Sale', 'List-Unsubscribe' => '<x>'], 'Sale!', knowsSender: false);
    ($this->connect)('gmail');
    InboxClassifierAgent::fake([['labels' => [['name' => 'Low priority', 'confidence' => 0.9]], 'needs_reply' => true]]);
    ReplyDrafterAgent::fake()->preventStrayPrompts();

    $this->patchJson("{$this->orb}/inbox", ['enabled' => true])->assertOk()->assertJsonPath('data.inbox.recent.0.archived', true)->assertJsonPath('data.inbox.recent.0.reply_status', null);
    Http::assertSent(fn (HttpRequest $request): bool => str_ends_with($request->url(), '/modify') && $request['removeLabelIds'] === ['INBOX']);
});

it('refuses to switch Smart Inbox on without it on the plan', function (): void {
    Plan::query()->update(['features' => []]);
    ($this->connect)('gmail');

    $this->patchJson("{$this->orb}/inbox", ['enabled' => true])->assertUnprocessable()->assertJsonPath('message', 'Smart Inbox is not on your plan. Upgrade to switch it on.');
});

it('keeps the member’s own labels', function (): void {
    $label = $this->postJson("{$this->orb}/inbox/labels", ['name' => 'Clients', 'definition' => 'From a paying client.'])->assertCreated()->json('data.label.id');
    $this->postJson("{$this->orb}/inbox/labels", ['name' => 'Clients', 'definition' => 'Twice.'])->assertUnprocessable();
    $this->patchJson("{$this->orb}/inbox/labels/{$label}", ['name' => 'Key clients', 'archives' => true])->assertOk()->assertJsonPath('data.label.name', 'Key clients')->assertJsonPath('data.label.archives', true);

    $other = Workspace::factory()->create();
    Passport::actingAs($other->owner);
    $this->deleteJson("/api/v1/workspaces/{$other->id}/orb/inbox/labels/{$label}")->assertNotFound();
    Passport::actingAs($this->workspace->owner);
    $this->deleteJson("{$this->orb}/inbox/labels/{$label}")->assertNoContent();
    expect(Inbox::query()->where('user_id', $this->workspace->owner_id)->sole()->labels()->count())->toBe(5);
});

it('splits addresses without breaking quoted names, and knows who can’t be answered', function (): void {
    expect(MailMessage::addresses('"Doe, Jane" <jane@a.test>, bob@b.test'))->toBe(['"Doe, Jane" <jane@a.test>', 'bob@b.test'])
        ->and(MailMessage::address('Jane <Jane@A.test>'))->toBe('jane@a.test')
        ->and(new MailMessage('1', '1', 'no-reply@x.test', null, [], [], '', null, null, '', [], false)->isFromNoReply())->toBeTrue();
});

it('prepares each outside meeting once, shortly before it, and spends nothing when none is near', function (): void {
    ($this->connect)('google_calendar');
    $event = fn (string $id, int $minutes, array $guests): array => ['id' => $id, 'status' => 'confirmed', 'summary' => "Call {$id}", 'start' => ['dateTime' => now()->addMinutes($minutes)->toRfc3339String()], 'attendees' => [['email' => 'me@acme.test', 'self' => true], ...$guests]];
    Http::fake(['www.googleapis.com/calendar/*' => Http::response(['items' => [
        $event('client', 20, [['email' => 'sam@client.test', 'displayName' => 'Sam']]),
        $event('team', 20, [['email' => 'ana@acme.test']]),
        $event('focus', 20, []),
        $event('later', 300, [['email' => 'sam@client.test']]),
    ]])]);
    RuntimeAgent::fake(['Sam runs procurement at Client.', 'Prepared the later one.']);

    $this->postJson("{$this->orb}/tasks", ['preset' => 'meeting_prep', 'options' => ['minutes_before' => 30]])->assertCreated()->assertJsonPath('data.task.origin', 'schedule');
    $this->postJson("{$this->orb}/tasks", ['preset' => 'meeting_prep'])->assertUnprocessable();
    $this->artisan('orb:prepare-meetings')->assertSuccessful();
    $this->artisan('orb:prepare-meetings')->assertSuccessful();

    expect(MeetingPrep::query()->sole()->title)->toBe('Call client');
    RuntimeAgent::assertPrompted(fn (AgentPrompt $prompt): bool => str_contains($prompt->prompt, 'Sam <sam@client.test>'));

    $meetings = $this->getJson("{$this->orb}/meetings")->assertOk()->assertJsonPath('data.connected', true)->assertJsonCount(3, 'data.meetings')->json('data.meetings');
    $later = collect($meetings)->firstWhere('title', 'Call later');
    expect(collect($meetings)->firstWhere('title', 'Call client')['prepared'])->toBeTrue()->and($later['prepared'])->toBeFalse();
    $this->postJson("{$this->orb}/meetings/prepare", ['key' => $later['key']])->assertAccepted();
    expect(MeetingPrep::query()->count())->toBe(2)->and(Task::query()->count())->toBe(1);
});

it('leaves a meeting unprepared when starting its brief fails, so the next attempt still prepares it', function (): void {
    ($this->connect)('google_calendar');
    Http::fake(['www.googleapis.com/calendar/*' => Http::response(['items' => [['id' => 'client', 'status' => 'confirmed', 'summary' => 'Call client', 'start' => ['dateTime' => now()->addMinutes(20)->toRfc3339String()], 'attendees' => [['email' => 'me@acme.test', 'self' => true], ['email' => 'sam@client.test']]]]])]);
    RuntimeAgent::fake(['Prepared.']);
    $this->postJson("{$this->orb}/tasks", ['preset' => 'meeting_prep', 'options' => ['minutes_before' => 30]])->assertCreated();
    Exceptions::fake();
    $failing = true;
    Turn::creating(function () use (&$failing): void {
        if ($failing) {
            throw new RuntimeException('The queue is down.');
        }
    });

    $this->artisan('orb:prepare-meetings')->assertSuccessful();
    expect(MeetingPrep::query()->count())->toBe(0);
    $this->getJson("{$this->orb}/meetings")->assertJsonPath('data.meetings.0.prepared', false);

    $failing = false;
    $this->artisan('orb:prepare-meetings')->assertSuccessful();

    expect(MeetingPrep::query()->sole()->run_id)->not->toBeNull();
});

it('opens a chat about an email from its suggested reply, only for the member\'s own mail', function (): void {
    RuntimeAgent::fake(['Here is a warmer version.']);
    $inbox = Inbox::query()->create(['workspace_id' => $this->workspace->id, 'user_id' => $this->workspace->owner_id, 'app' => 'gmail']);
    $email = InboxMessage::query()->create(['inbox_id' => $inbox->id, 'provider_message_id' => 'm1', 'from' => 'Sam <sam@client.test>', 'subject' => 'Quote?', 'received_at' => now(), 'status' => 'sorted', 'reply' => 'Yes, by Friday.', 'reply_status' => 'suggested']);

    $this->postJson("{$this->orb}/inbox/messages/{$email->id}/chat", ['note' => 'Make it warmer.'])
        ->assertCreated()
        ->assertJsonPath('data.thread.title', 'Reply: Quote?')
        ->assertJsonPath('data.thread.kind', 'topic');

    expect($email->refresh()->reply_status->value)->toBe('accepted');
    RuntimeAgent::assertPrompted(fn (AgentPrompt $prompt): bool => str_contains($prompt->prompt, 'Yes, by Friday.') && str_contains($prompt->prompt, 'Make it warmer.'));

    $other = User::factory()->create();
    $this->workspace->members()->create(['user_id' => $other->id, 'role' => 'member', 'joined_at' => now()]);
    Passport::actingAs($other);
    $this->postJson("{$this->orb}/inbox/messages/{$email->id}/chat")->assertNotFound();
});

it('limits how often the inbox is switched on, but not other changes', function (): void {
    foreach (range(1, 10) as $attempt) {
        $this->patchJson("{$this->orb}/inbox", ['enabled' => true])->assertUnprocessable();
    }

    $this->patchJson("{$this->orb}/inbox", ['enabled' => true])->assertTooManyRequests();
    $this->patchJson("{$this->orb}/inbox", ['draft_replies' => false])->assertOk();
});

it('sorts every message of a burst past the first hundred, however many checks it takes', function (): void {
    $ids = array_map(fn (int $number): string => sprintf('m%03d', $number), range(1, 101));
    Http::fake(function (HttpRequest $request) use ($ids) {
        $path = str_replace('/gmail/v1/users/me', '', (string) parse_url($request->url(), PHP_URL_PATH));

        return match (true) {
            $path === '/profile' => Http::response(['emailAddress' => 'me@acme.test']),
            $path === '/labels' && $request->method() === 'GET' => Http::response(['labels' => []]),
            $path === '/labels' => Http::response(['id' => 'Label_'.hash('crc32b', (string) $request['name'])]),
            $path === '/messages' => Http::response(['messages' => array_map(fn (string $id): array => ['id' => $id], array_slice($ids, 0, (int) $request['maxResults']))]),
            str_ends_with($path, '/modify') => Http::response(['id' => 'x']),
            default => Http::response(['id' => basename($path), 'threadId' => 't1', 'internalDate' => (string) now()->addMinute()->getTimestampMs(), 'labelIds' => ['INBOX'], 'payload' => ['mimeType' => 'text/plain', 'body' => ['data' => rtrim(strtr(base64_encode('Hello'), '+/', '-_'), '=')], 'headers' => [['name' => 'From', 'value' => 'a@b.test'], ['name' => 'Subject', 'value' => 'Hi']]]]),
        };
    });
    InboxClassifierAgent::fake(array_fill(0, 120, ['labels' => [], 'needs_reply' => false]));
    ($this->connect)('gmail');

    $this->patchJson("{$this->orb}/inbox", ['enabled' => true])->assertOk();

    foreach (range(1, 6) as $pass) {
        $this->artisan('orb:sort-inboxes')->assertSuccessful();
    }

    expect(InboxMessage::query()->count())->toBe(101)->and(InboxMessage::query()->where('provider_message_id', 'm101')->exists())->toBeTrue();
});
