<?php

declare(strict_types=1);

use App\Enums\Integrations\ConnectorCredentialScope;
use App\Enums\Workspaces\Role;
use App\Models\Agents\Agent;
use App\Models\Auth\User;
use App\Models\Integrations\Connector;
use App\Models\Integrations\ConnectorCredential;
use App\Models\Workspaces\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Http::preventStrayRequests();
    $this->workspace = Workspace::factory()->create();
    $this->url = "/api/v1/workspaces/{$this->workspace->id}/nodes/options";
    Passport::actingAs($this->workspace->owner);
});

/** Connect an account for an app, making the app first when it isn't there yet. */
function optionsAccount(Workspace $workspace, string $key, string $token = 'token-123'): ConnectorCredential
{
    $connector = Connector::query()->where('key', $key)->first() ?? Connector::factory()->create(['key' => $key, 'name' => Str::headline($key)]);

    return ConnectorCredential::query()->create(['workspace_id' => $workspace->id, 'connector_id' => $connector->id, 'name' => $token, 'data' => ['access_token' => $token]]);
}

it("lists the member's spreadsheets from google drive with the connected account", function (): void {
    optionsAccount($this->workspace, 'google_sheets', 'sheets-token');
    Http::fake(['www.googleapis.com/drive/v3/files*' => Http::response([
        'files' => [['id' => 'sheet-1', 'name' => 'Budget 2026', 'modifiedTime' => '2026-09-01T10:00:00Z']],
        'nextPageToken' => 'page-2',
    ])]);

    $this->postJson($this->url, ['type' => 'google_sheets_get_values', 'field' => 'spreadsheet_id', 'search' => "Budget's"])
        ->assertOk()
        ->assertJsonPath('data.options.0.value', 'sheet-1')
        ->assertJsonPath('data.options.0.label', 'Budget 2026')
        ->assertJsonPath('data.next_cursor', 'page-2');

    Http::assertSent(function (Request $request): bool {
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
        $q = is_string($query['q'] ?? null) ? $query['q'] : '';

        return $request->hasHeader('Authorization', 'Bearer sheets-token')
            && str_contains($q, "mimeType = 'application/vnd.google-apps.spreadsheet'")
            && str_contains($q, "name contains 'Budget\\'s'");
    });
});

it("lists a spreadsheet's tabs as ready-to-use ranges", function (): void {
    optionsAccount($this->workspace, 'google_sheets');
    Http::fake(['sheets.googleapis.com/v4/spreadsheets/sheet-1*' => Http::response(['sheets' => [
        ['properties' => ['sheetId' => 2, 'title' => 'Q1 Sales', 'index' => 1, 'gridProperties' => ['rowCount' => 100, 'columnCount' => 5]]],
        ['properties' => ['sheetId' => 1, 'title' => 'Sheet1', 'index' => 0, 'gridProperties' => ['rowCount' => 1000, 'columnCount' => 26]]],
    ]])]);

    expect($this->postJson($this->url, ['type' => 'google_sheets_append_values', 'field' => 'range', 'config' => ['spreadsheet_id' => 'sheet-1']])->assertOk()->json('data.options'))->toBe([
        ['value' => 'Sheet1', 'label' => 'Sheet1', 'description' => '1000 rows × 26 columns'],
        ['value' => "'Q1 Sales'", 'label' => 'Q1 Sales', 'description' => '100 rows × 5 columns'],
    ]);
});

it('asks for the spreadsheet, typed in, before listing its tabs', function (): void {
    optionsAccount($this->workspace, 'google_sheets');

    $this->postJson($this->url, ['type' => 'google_sheets_get_values', 'field' => 'range'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['config.spreadsheet_id']);
    $this->postJson($this->url, ['type' => 'google_sheets_get_values', 'field' => 'range', 'config' => ['spreadsheet_id' => '{{ nodes.find.output.id }}']])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['config.spreadsheet_id']);

    Http::assertNothingSent();
});

it('filters slack channels by the search, and turns a slack error into a readable message', function (): void {
    optionsAccount($this->workspace, 'slack');
    Http::fakeSequence('slack.com/api/conversations.list*')
        ->push(['ok' => true, 'channels' => [['id' => 'C1', 'name' => 'general'], ['id' => 'C2', 'name' => 'eng-alerts', 'is_private' => true]], 'response_metadata' => ['next_cursor' => '']])
        ->push(['ok' => false, 'error' => 'invalid_auth']);

    $this->postJson($this->url, ['type' => 'slack_post_message', 'field' => 'channel', 'search' => 'ENG'])
        ->assertOk()
        ->assertJsonPath('data.options', [['value' => 'C2', 'label' => '#eng-alerts', 'description' => 'Private channel']]);
    $this->postJson($this->url, ['type' => 'slack_post_message', 'field' => 'channel'])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Slack rejected the connected account. Reconnect it in Apps.');
});

it("does not echo an app's error body", function (): void {
    optionsAccount($this->workspace, 'google_drive');
    Http::fake(['www.googleapis.com/*' => Http::response(['error' => ['message' => 'internal secret detail']], 500)]);

    $this->postJson($this->url, ['type' => 'google_drive_get_file', 'field' => 'file_id'])
        ->assertUnprocessable()
        ->assertJsonPath('message', "Couldn't load options from Google Drive (HTTP 500).");
});

it("lists a repository's issues with numeric values and pages by github page number", function (): void {
    optionsAccount($this->workspace, 'github');
    Http::fake(['api.github.com/repos/acme/widgets/issues*' => Http::response([
        ['number' => 7, 'title' => 'Fix login', 'state' => 'open'],
        ['number' => 8, 'title' => 'Add SSO', 'state' => 'closed', 'pull_request' => []],
    ])]);

    $this->postJson($this->url, ['type' => 'github_create_comment', 'field' => 'issue_number', 'config' => ['repo' => 'acme/widgets'], 'cursor' => '2'])
        ->assertOk()
        ->assertJsonPath('data.options.0', ['value' => 7, 'label' => '#7 Fix login', 'description' => 'Issue · open'])
        ->assertJsonPath('data.options.1.description', 'Pull request · closed')
        ->assertJsonPath('data.next_cursor', null);

    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'page=2'));
});

it('loads gmail messages with their subject and sender', function (): void {
    optionsAccount($this->workspace, 'gmail');
    Http::fake([
        'gmail.googleapis.com/gmail/v1/users/me/messages?*' => Http::response(['messages' => [['id' => 'm1', 'threadId' => 't1']]]),
        'gmail.googleapis.com/gmail/v1/users/me/messages/m1*' => Http::response(['payload' => ['headers' => [
            ['name' => 'Subject', 'value' => 'Invoice #42'],
            ['name' => 'From', 'value' => 'Billing <billing@example.com>'],
        ]]]),
    ]);

    $this->postJson($this->url, ['type' => 'gmail_get_message', 'field' => 'message_id'])
        ->assertOk()
        ->assertJsonPath('data.options', [['value' => 'm1', 'label' => 'Invoice #42', 'description' => 'Billing <billing@example.com>']]);

    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'metadataHeaders=Subject&metadataHeaders=From'));
});

it('pages outlook folders by offset, never by an address the app sends', function (): void {
    optionsAccount($this->workspace, 'outlook');
    Http::fake(['graph.microsoft.com/v1.0/me/mailFolders*' => Http::response([
        'value' => [['id' => 'f1', 'displayName' => 'Inbox', 'totalItemCount' => 3]],
        '@odata.nextLink' => 'https://evil.example/steal',
    ])]);

    $this->postJson($this->url, ['type' => 'outlook_move_message', 'field' => 'folder'])
        ->assertOk()
        ->assertJsonPath('data.options.0', ['value' => 'f1', 'label' => 'Inbox', 'description' => '3 messages'])
        ->assertJsonPath('data.next_cursor', null);
});

it('uses the account the step names, and refuses one from another workspace', function (): void {
    optionsAccount($this->workspace, 'github', 'default-token');
    $pinned = optionsAccount($this->workspace, 'github', 'pinned-token');
    $foreign = optionsAccount(Workspace::factory()->create(), 'github', 'foreign-token');
    Http::fake(['api.github.com/*' => Http::response([])]);

    $this->postJson($this->url, ['type' => 'github_get_repo', 'field' => 'repo', 'config' => ['credential_id' => $pinned->id, 'access_token' => 'client-supplied']])->assertOk();
    $this->postJson($this->url, ['type' => 'github_get_repo', 'field' => 'repo', 'config' => ['credential_id' => $foreign->id]])->assertUnprocessable();

    Http::assertSent(fn (Request $request): bool => $request->hasHeader('Authorization', 'Bearer pinned-token'));
    Http::assertNotSent(fn (Request $request): bool => $request->hasHeader('Authorization', 'Bearer foreign-token') || $request->hasHeader('Authorization', 'Bearer client-supplied'));
});

it("does not use another member's personal account", function (): void {
    $teammate = workspaceMember($this->workspace, Role::Admin);
    optionsAccount($this->workspace, 'slack')->forceFill(['scope' => ConnectorCredentialScope::Personal, 'created_by' => $this->workspace->owner_id])->save();
    Passport::actingAs($teammate);

    $this->postJson($this->url, ['type' => 'slack_post_message', 'field' => 'channel'])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Connect a Slack account (or choose one in Account) to load this list.');

    Http::assertNothingSent();
});

it("lists this workspace's agents without any connected account", function (): void {
    $agent = Agent::query()->create(['workspace_id' => $this->workspace->id, 'name' => 'Support Bot', 'slug' => 'support-bot']);
    Agent::query()->create(['workspace_id' => Workspace::factory()->create()->id, 'name' => 'Foreign Bot', 'slug' => 'foreign-bot']);

    expect(collect($this->postJson($this->url, ['type' => 'agent', 'field' => 'agent_id'])->assertOk()->json('data.options'))->pluck('value')->all())->toBe([$agent->id]);
});

it('refuses a field that has no choices and an unknown node type', function (): void {
    $this->postJson($this->url, ['type' => 'slack_post_message', 'field' => 'text'])->assertUnprocessable()->assertJsonValidationErrors(['field']);
    $this->postJson($this->url, ['type' => 'nope', 'field' => 'channel'])->assertUnprocessable()->assertJsonValidationErrors(['type']);
});

it('forbids people outside the workspace', function (): void {
    Passport::actingAs(User::factory()->create());

    $this->postJson($this->url, ['type' => 'agent', 'field' => 'agent_id'])->assertForbidden();
});
