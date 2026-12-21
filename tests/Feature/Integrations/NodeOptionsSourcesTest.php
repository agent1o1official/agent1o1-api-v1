<?php

declare(strict_types=1);

use App\Exceptions\Integrations\ConnectorFailed;
use App\Models\Agents\Agent;
use App\Models\Workspaces\Workspace;
use App\Services\Agents\Nodes\AgentOptions;
use App\Services\Integrations\Apps\GitHub\GitHubOptions;
use App\Services\Integrations\Apps\Gmail\GmailOptions;
use App\Services\Integrations\Apps\GoogleAnalytics\GoogleAnalyticsOptions;
use App\Services\Integrations\Apps\GoogleCalendar\GoogleCalendarOptions;
use App\Services\Integrations\Apps\GoogleDocs\GoogleDocsOptions;
use App\Services\Integrations\Apps\GoogleDrive\GoogleDriveOptions;
use App\Services\Integrations\Apps\GoogleForms\GoogleFormsOptions;
use App\Services\Integrations\Apps\GoogleSearchConsole\GoogleSearchConsoleOptions;
use App\Services\Integrations\Apps\GoogleSheets\GoogleSheetsOptions;
use App\Services\Integrations\Apps\GoogleSlides\GoogleSlidesOptions;
use App\Services\Integrations\Apps\GoogleTasks\GoogleTasksOptions;
use App\Services\Integrations\Apps\Outlook\OutlookOptions;
use App\Services\Integrations\Apps\Slack\SlackOptions;
use App\Services\Integrations\Apps\YouTube\YouTubeOptions;
use App\Services\Integrations\Options\NodeOptionsPage;
use App\Services\Integrations\Options\NodeOptionsQuery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Http::preventStrayRequests();
});

/**
 * Get a query for choices with a token, as the account would load them.
 *
 * @param  array<string, mixed>  $config
 */
function optionsQuery(array $config = [], ?string $search = null, ?string $cursor = null): NodeOptionsQuery
{
    $workspace = Workspace::factory()->create();

    return new NodeOptionsQuery($workspace, $workspace->owner, $config, 'test-token', $search, $cursor);
}

/*
 * Each source turns a realistic app answer into choices: the first choice and the next-page cursor are checked against what the app sent.
 */
dataset('provider sources', [
    'slack users' => [SlackOptions::class, 'slack.users', [], [
        'slack.com/api/users.list*' => ['ok' => true, 'members' => [
            ['id' => 'USLACKBOT', 'name' => 'slackbot'],
            ['id' => 'U9', 'name' => 'gone', 'deleted' => true],
            ['id' => 'U1', 'name' => 'ada', 'real_name' => 'Ada Lovelace'],
        ], 'response_metadata' => ['next_cursor' => 'dXNlcjpVMDYx']],
    ], ['value' => 'U1', 'label' => 'Ada Lovelace', 'description' => '@ada'], 'dXNlcjpVMDYx'],

    'gmail labels' => [GmailOptions::class, 'gmail.labels', [], [
        'gmail.googleapis.com/*' => ['labels' => [
            ['id' => 'INBOX', 'name' => 'INBOX', 'type' => 'system'],
            ['id' => 'Label_1', 'name' => 'Receipts', 'type' => 'user'],
        ]],
    ], ['value' => 'Label_1', 'label' => 'Receipts'], null],

    'gmail threads' => [GmailOptions::class, 'gmail.threads', [], [
        'gmail.googleapis.com/*' => ['threads' => [['id' => 't1', 'snippet' => 'Tom &amp; Jerry']], 'nextPageToken' => 'p2'],
    ], ['value' => 't1', 'label' => 'Tom & Jerry'], 'p2'],

    'github repos' => [GitHubOptions::class, 'github.repos', [], [
        'api.github.com/user/repos*' => [['full_name' => 'acme/widgets', 'private' => true]],
    ], ['value' => 'acme/widgets', 'label' => 'acme/widgets', 'description' => 'Private'], null],

    'github owners' => [GitHubOptions::class, 'github.owners', [], [
        'api.github.com/user/orgs*' => [['login' => 'acme', 'description' => 'Acme Inc']],
    ], ['value' => 'acme', 'label' => 'acme', 'description' => 'Acme Inc'], null],

    'github branches' => [GitHubOptions::class, 'github.branches', ['repo' => 'acme/widgets'], [
        'api.github.com/repos/acme/widgets/branches*' => [['name' => 'main'], ['commit' => []]],
    ], ['value' => 'main', 'label' => 'main'], null],

    'github labels' => [GitHubOptions::class, 'github.labels', ['repo' => 'acme/widgets'], [
        'api.github.com/repos/acme/widgets/labels*' => [['name' => 'bug', 'description' => 'Something is broken']],
    ], ['value' => 'bug', 'label' => 'bug', 'description' => 'Something is broken'], null],

    'github assignees' => [GitHubOptions::class, 'github.assignees', ['repo' => 'acme/widgets'], [
        'api.github.com/repos/acme/widgets/assignees*' => [['login' => 'octocat']],
    ], ['value' => 'octocat', 'label' => 'octocat'], null],

    'drive files' => [GoogleDriveOptions::class, 'google_drive.files', [], [
        'www.googleapis.com/drive/v3/files*' => ['files' => [['id' => 'f1', 'name' => 'Notes.pdf', 'mimeType' => 'application/pdf']]],
    ], ['value' => 'f1', 'label' => 'Notes.pdf', 'description' => 'Pdf'], null],

    'drive folders' => [GoogleDriveOptions::class, 'google_drive.folders', [], [
        'www.googleapis.com/drive/v3/files*' => ['files' => [['id' => 'dir1', 'name' => 'Invoices', 'mimeType' => 'application/vnd.google-apps.folder']]],
    ], ['value' => 'dir1', 'label' => 'Invoices'], null],

    'tasks lists' => [GoogleTasksOptions::class, 'google_tasks.lists', [], [
        'tasks.googleapis.com/tasks/v1/users/@me/lists*' => ['items' => [['id' => 'l1', 'title' => 'Work']], 'nextPageToken' => 'n2'],
    ], ['value' => 'l1', 'label' => 'Work'], 'n2'],

    'tasks open tasks' => [GoogleTasksOptions::class, 'google_tasks.tasks', ['task_list_id' => 'l1'], [
        'tasks.googleapis.com/tasks/v1/lists/l1/tasks*' => ['items' => [['id' => 't1', 'title' => 'Pay rent', 'due' => '2026-03-05T00:00:00.000Z']]],
    ], ['value' => 't1', 'label' => 'Pay rent', 'description' => 'Due Mar 5, 2026'], null],

    'forms' => [GoogleFormsOptions::class, 'google_forms.forms', [], [
        'www.googleapis.com/drive/v3/files*' => ['files' => [['id' => 'f1', 'name' => 'Feedback']]],
    ], ['value' => 'f1', 'label' => 'Feedback'], null],

    'slides presentations' => [GoogleSlidesOptions::class, 'google_slides.presentations', [], [
        'www.googleapis.com/drive/v3/files*' => ['files' => [['id' => 'p1', 'name' => 'Review']]],
    ], ['value' => 'p1', 'label' => 'Review'], null],

    'analytics properties' => [GoogleAnalyticsOptions::class, 'google_analytics.properties', [], [
        'analyticsadmin.googleapis.com/v1beta/accountSummaries*' => ['accountSummaries' => [
            ['displayName' => 'Acme', 'propertySummaries' => [['property' => 'properties/111', 'displayName' => 'Web']]],
        ]],
    ], ['value' => '111', 'label' => 'Web', 'description' => 'Acme'], null],

    'search console sites' => [GoogleSearchConsoleOptions::class, 'google_search_console.sites', [], [
        'www.googleapis.com/webmasters/v3/sites*' => ['siteEntry' => [['siteUrl' => 'sc-domain:example.com', 'permissionLevel' => 'siteOwner']]],
    ], ['value' => 'sc-domain:example.com', 'label' => 'sc-domain:example.com', 'description' => 'Owner'], null],

    'youtube playlists' => [YouTubeOptions::class, 'google_youtube.playlists', [], [
        'www.googleapis.com/youtube/v3/playlists*' => ['items' => [['id' => 'PL1', 'snippet' => ['title' => 'Favourites'], 'contentDetails' => ['itemCount' => 12]]]],
    ], ['value' => 'PL1', 'label' => 'Favourites', 'description' => '12 videos'], null],

    'docs documents' => [GoogleDocsOptions::class, 'google_docs.documents', [], [
        'www.googleapis.com/drive/v3/files*' => ['files' => [['id' => 'd1', 'name' => 'Spec']], 'nextPageToken' => 'n2'],
    ], ['value' => 'd1', 'label' => 'Spec'], 'n2'],

    'calendar calendars' => [GoogleCalendarOptions::class, 'google_calendar.calendars', [], [
        'www.googleapis.com/calendar/v3/users/me/calendarList*' => ['items' => [
            ['id' => 'team@group.calendar.google.com', 'summary' => 'Team'],
            ['id' => 'me@example.com', 'summary' => 'Me', 'primary' => true],
        ]],
    ], ['value' => 'primary', 'label' => 'Me', 'description' => 'Primary calendar'], null],

    'calendar events' => [GoogleCalendarOptions::class, 'google_calendar.events', ['calendar_id' => 'team@group.calendar.google.com'], [
        'www.googleapis.com/calendar/v3/calendars/team%40group.calendar.google.com/events*' => ['items' => [
            ['id' => 'e1', 'summary' => 'Standup', 'start' => ['dateTime' => '2026-10-06T09:00:00Z']],
        ]],
    ], ['value' => 'e1', 'label' => 'Standup', 'description' => '2026-10-06T09:00:00Z'], null],

    'outlook messages' => [OutlookOptions::class, 'outlook.messages', [], [
        'graph.microsoft.com/v1.0/me/mailFolders/inbox/messages*' => ['value' => [
            ['id' => 'm1', 'subject' => '', 'from' => ['emailAddress' => ['address' => 'a@example.com']]],
        ]],
    ], ['value' => 'm1', 'label' => '(no subject)', 'description' => 'a@example.com'], null],

    'outlook calendars' => [OutlookOptions::class, 'outlook.calendars', [], [
        'graph.microsoft.com/v1.0/me/calendars*' => ['value' => [['id' => 'AAMk_1=', 'name' => 'Calendar', 'isDefaultCalendar' => true]]],
    ], ['value' => 'AAMk_1=', 'label' => 'Calendar', 'description' => 'Main calendar'], null],

    'outlook events' => [OutlookOptions::class, 'outlook.events', [], [
        'graph.microsoft.com/v1.0/me/calendarView*' => ['value' => [['id' => 'ev1', 'subject' => 'Review', 'start' => ['dateTime' => '2026-10-07T10:00:00']]]],
    ], ['value' => 'ev1', 'label' => 'Review', 'description' => '2026-10-07T10:00:00'], null],
]);

it('maps app answers into choices', function (string $class, string $source, array $config, array $fakes, array $firstOption, ?string $nextCursor): void {
    Http::fake(array_map(fn (array $body) => Http::response($body), $fakes));

    $page = resolve($class)->load($source, optionsQuery($config))->toArray();

    expect($page['options'][0])->toBe($firstOption)
        ->and($page['next_cursor'])->toBe($nextCursor);
    Http::assertSent(fn (Request $request): bool => $request->hasHeader('Authorization', 'Bearer test-token'));
})->with('provider sources');

it('quotes sheet tab names only when sheets needs them', function (string $title, string $range): void {
    expect(GoogleSheetsOptions::a1SheetName($title))->toBe($range);
})->with([
    ['Sheet1', 'Sheet1'],
    ['Q1 Sales', "'Q1 Sales'"],
    ["Bob's", "'Bob''s'"],
    ['AB12', "'AB12'"],
    ['R1C1', "'R1C1'"],
    ['2026', "'2026'"],
]);

it('refuses a repository that is not owner/name before calling github', function (string $repo): void {
    expect(fn (): NodeOptionsPage => resolve(GitHubOptions::class)->load('github.branches', optionsQuery(['repo' => $repo])))->toThrow(ValidationException::class);

    Http::assertNothingSent();
})->with(['widgets', 'acme/..', 'acme/widgets/../../user', 'acme/widgets?x=1', '']);

it('ignores a page cursor that is not a number instead of forwarding it', function (): void {
    Http::fake(['api.github.com/*' => Http::response([])]);

    resolve(GitHubOptions::class)->load('github.repos', optionsQuery(cursor: '2; drop table'));

    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'page=1'));
});

it('escapes quotes in a drive name search, and lists only folders for the folder picker', function (): void {
    Http::fake(['www.googleapis.com/*' => Http::response(['files' => []])]);

    resolve(GoogleDriveOptions::class)->load('google_drive.files', optionsQuery(search: "Bob's \\ notes"));
    resolve(GoogleDriveOptions::class)->load('google_drive.folders', optionsQuery());

    $queries = Http::recorded()->map(function (array $pair): string {
        parse_str((string) parse_url($pair[0]->url(), PHP_URL_QUERY), $query);

        return is_string($query['q'] ?? null) ? $query['q'] : '';
    });

    expect($queries[0])->toContain("name contains 'Bob\\'s \\\\ notes'")
        ->and($queries[1])->toContain("mimeType = 'application/vnd.google-apps.folder'");
});

it('names a gmail message by its id when its details cannot be read', function (): void {
    Http::fake([
        'gmail.googleapis.com/gmail/v1/users/me/messages?*' => Http::response(['messages' => [['id' => 'm1']]]),
        'gmail.googleapis.com/gmail/v1/users/me/messages/m1*' => Http::response([], 500),
    ]);

    expect(resolve(GmailOptions::class)->load('gmail.messages', optionsQuery())->toArray()['options'])->toBe([['value' => 'm1', 'label' => '(no subject)']]);
});

it('reports an app that cannot be reached', function (): void {
    Http::fake(fn (): never => throw new ConnectionException('timed out'));

    expect(fn (): NodeOptionsPage => resolve(OutlookOptions::class)->load('outlook.folders', optionsQuery()))->toThrow(ConnectorFailed::class, "Couldn't reach Outlook. Try again in a moment.");
});

it('searches workspace agents case-insensitively and literally', function (): void {
    $query = optionsQuery(search: '50%');
    Agent::query()->create(['workspace_id' => $query->workspace->id, 'name' => 'Discount 50% bot', 'slug' => 'discount-50']);
    Agent::query()->create(['workspace_id' => $query->workspace->id, 'name' => 'Discount 500 bot', 'slug' => 'discount-500']);

    expect(collect(resolve(AgentOptions::class)->load('workspace.agents', $query)->toArray()['options'])->pluck('label')->all())->toBe(['Discount 50% bot']);
})->skip(fn (): bool => config('database.default') === 'sqlite', 'SQLite has no default LIKE escape character.');
