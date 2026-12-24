<?php

declare(strict_types=1);

use App\Data\Integrations\NodeContext;
use App\Exceptions\Integrations\ConnectorFailed;
use App\Models\Integrations\Connector;
use App\Models\Integrations\ConnectorCredential;
use App\Models\Workspaces\Workspace;
use App\Services\Integrations\Apps\GoogleSheets\Nodes\GoogleSheetsAppendValuesNode;
use App\Services\Integrations\Apps\GoogleSheets\Nodes\GoogleSheetsGetValuesNode;
use App\Services\Integrations\Apps\GoogleSheets\Nodes\GoogleSheetsListUpdatedRowsNode;
use App\Services\Integrations\Apps\GoogleSheets\Nodes\GoogleSheetsUpdateValuesNode;
use App\Services\Integrations\Registry\AsNode;
use App\Services\Integrations\Registry\NodeRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Http::preventStrayRequests();
    syncSetup('connectors');
    $this->workspace = Workspace::factory()->create();
    $this->credential = ConnectorCredential::query()->create([
        'workspace_id' => $this->workspace->id,
        'connector_id' => Connector::query()->where('key', 'google_sheets')->sole()->id,
        'name' => 'Main',
        'data' => ['access_token' => 'ya29-test'],
    ]);
});

/**
 * Run a Google Sheets node with the workspace's connected account.
 *
 * @param  array<string, mixed>  $config
 *
 * @return array<string, mixed>
 */
function runGoogleSheetsNode(string $type, array $config = []): array
{
    return resolve(NodeRegistry::class)->resolve($type)->execute(new NodeContext(test()->workspace->id), $config);
}

it('registers every google sheets node under its own type string', function (): void {
    $registry = resolve(NodeRegistry::class);

    $types = [
        'google_sheets_get_values' => GoogleSheetsGetValuesNode::class,
        'google_sheets_append_values' => GoogleSheetsAppendValuesNode::class,
        'google_sheets_update_values' => GoogleSheetsUpdateValuesNode::class,
    ];

    foreach ($types as $type => $class) {
        expect($registry->has($type))->toBeTrue();
        $node = $registry->resolve($type);
        expect($node)->toBeInstanceOf($class)
            ->and(AsNode::of($node::class)?->category)->toBe('google_sheets');
    }
});

it('gets values for a range', function (): void {
    Http::fake(['sheets.googleapis.com/*' => Http::response(['values' => [['a', 'b']]])]);

    $output = runGoogleSheetsNode('google_sheets_get_values', [
        'spreadsheet_id' => 'sheet1',
        'range' => 'Sheet1!A1:B1',
    ]);

    expect($output)->toBe(['values' => [['a', 'b']]]);
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/v4/spreadsheets/sheet1/values/Sheet1!A1:B1')
        && $request->hasHeader('Authorization', 'Bearer ya29-test'));
});

it('encodes a quoted tab name picked from the sheet dropdown', function (): void {
    Http::fake(['sheets.googleapis.com/*' => Http::response(['updates' => ['updatedRows' => 1]])]);

    runGoogleSheetsNode('google_sheets_append_values', [
        'spreadsheet_id' => 'sheet1',
        'range' => "'Q1 Sales'!A:B",
        'values' => ['a', 'b'],
    ]);

    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/v4/spreadsheets/sheet1/values/%27Q1%20Sales%27!A:B:append?valueInputOption=USER_ENTERED'));
});

it('appends a row of values', function (): void {
    Http::fake(['sheets.googleapis.com/*' => Http::response(['updates' => ['updatedRows' => 1]])]);

    runGoogleSheetsNode('google_sheets_append_values', [
        'spreadsheet_id' => 'sheet1',
        'range' => 'Sheet1!A:B',
        'values' => ['a', 'b'],
    ]);

    Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
        && str_contains($request->url(), '/values/Sheet1!A:B:append')
        && str_contains($request->url(), 'valueInputOption=USER_ENTERED')
        && $request['values'] === [['a', 'b']]);
});

it('overwrites values for a range', function (): void {
    Http::fake(['sheets.googleapis.com/*' => Http::response(['updatedCells' => 2])]);

    runGoogleSheetsNode('google_sheets_update_values', [
        'spreadsheet_id' => 'sheet1',
        'range' => 'Sheet1!A1:B1',
        'values' => ['x', 'y'],
    ]);

    Http::assertSent(fn (Request $request): bool => $request->method() === 'PUT'
        && str_contains($request->url(), '/values/Sheet1!A1:B1')
        && $request['values'] === [['x', 'y']]);
});

it('throws when sheets answers a non-2xx status', function (): void {
    Http::fake(['sheets.googleapis.com/*' => Http::response(['error' => ['message' => 'Requested entity was not found.']], 404)]);

    expect(fn (): array => runGoogleSheetsNode('google_sheets_get_values', ['spreadsheet_id' => 'missing', 'range' => 'A1:B1']))
        ->toThrow(RuntimeException::class, 'Requested entity was not found.');
});

it('throws when no account is connected', function (): void {
    $this->credential->delete();

    expect(fn (): array => runGoogleSheetsNode('google_sheets_get_values', ['spreadsheet_id' => 's1', 'range' => 'A1']))
        ->toThrow(ConnectorFailed::class, 'Connect a');
});

it('registers the spreadsheet management and lookup nodes', function (): void {
    $registry = resolve(NodeRegistry::class);

    foreach ([
        'google_sheets_create_spreadsheet', 'google_sheets_get_spreadsheet_info', 'google_sheets_add_sheet',
        'google_sheets_clear_range', 'google_sheets_delete_rows', 'google_sheets_lookup_rows',
    ] as $type) {
        expect($registry->has($type))->toBeTrue()
            ->and(AsNode::of($registry->resolve($type)::class)?->category)->toBe('google_sheets');
    }
});

it('creates a spreadsheet and writes the header row to its first tab', function (): void {
    Http::fake([
        'sheets.googleapis.com/v4/spreadsheets' => Http::response([
            'spreadsheetId' => 'new1',
            'spreadsheetUrl' => 'https://docs.google.com/spreadsheets/d/new1',
            'properties' => ['title' => 'Report'],
            'sheets' => [['properties' => ['title' => 'Q1 Sales']]],
        ]),
        'sheets.googleapis.com/*' => Http::response(['updates' => ['updatedRows' => 1]]),
    ]);

    $output = runGoogleSheetsNode('google_sheets_create_spreadsheet', [
        'title' => 'Report',
        'sheet_title' => 'Q1 Sales',
        'header' => ['Name', 'Email'],
    ]);

    expect($output)->toBe(['spreadsheet_id' => 'new1', 'url' => 'https://docs.google.com/spreadsheets/d/new1', 'title' => 'Report']);
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/v4/spreadsheets/new1/values/%27Q1%20Sales%27!A1:append')
        && $request['values'] === [['Name', 'Email']]);
});

it('creates a spreadsheet without a header write when none is given', function (): void {
    Http::fake(['sheets.googleapis.com/*' => Http::response(['spreadsheetId' => 'new2', 'properties' => ['title' => 'Empty']])]);

    runGoogleSheetsNode('google_sheets_create_spreadsheet', ['title' => 'Empty']);

    Http::assertSentCount(1);
});

it('summarises a spreadsheet and its tabs', function (): void {
    Http::fake(['sheets.googleapis.com/*' => Http::response([
        'spreadsheetId' => 'sheet1',
        'spreadsheetUrl' => 'https://docs.google.com/spreadsheets/d/sheet1',
        'properties' => ['title' => 'Report', 'locale' => 'en_US', 'timeZone' => 'Asia/Kolkata'],
        'sheets' => [['properties' => ['sheetId' => 0, 'title' => 'Sheet1', 'index' => 0, 'gridProperties' => ['rowCount' => 1000, 'columnCount' => 26]]]],
    ])]);

    $output = runGoogleSheetsNode('google_sheets_get_spreadsheet_info', ['spreadsheet_id' => 'sheet1']);

    expect($output['title'])->toBe('Report')
        ->and($output['sheets'])->toBe([['sheet_id' => 0, 'title' => 'Sheet1', 'index' => 0, 'row_count' => 1000, 'column_count' => 26]]);
});

it('adds a tab and returns its id', function (): void {
    Http::fake(['sheets.googleapis.com/*' => Http::response(['replies' => [['addSheet' => ['properties' => ['sheetId' => 77, 'title' => 'April', 'index' => 2]]]]])]);

    $output = runGoogleSheetsNode('google_sheets_add_sheet', ['spreadsheet_id' => 'sheet1', 'title' => 'April']);

    expect($output)->toBe(['sheet_id' => 77, 'title' => 'April', 'index' => 2]);
    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/v4/spreadsheets/sheet1:batchUpdate')
        && $request['requests'][0]['addSheet']['properties']['title'] === 'April');
});

it('clears a range with an empty request body', function (): void {
    Http::fake(['sheets.googleapis.com/*' => Http::response(['clearedRange' => 'Sheet1!A2:D100'])]);

    runGoogleSheetsNode('google_sheets_clear_range', ['spreadsheet_id' => 'sheet1', 'range' => 'Sheet1!A2:D100']);

    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/values/Sheet1!A2:D100:clear')
        && $request->method() === 'POST'
        && $request->body() === '');
});

it('deletes rows from a tab found by name', function (): void {
    Http::fake([
        'sheets.googleapis.com/v4/spreadsheets/sheet1?*' => Http::response(['sheets' => [
            ['properties' => ['sheetId' => 0, 'title' => 'Sheet1']],
            ['properties' => ['sheetId' => 42, 'title' => "Q1 'Sales'"]],
        ]]),
        'sheets.googleapis.com/*' => Http::response(['replies' => [[]]]),
    ]);

    $output = runGoogleSheetsNode('google_sheets_delete_rows', [
        'spreadsheet_id' => 'sheet1', 'range' => "'Q1 ''Sales'''", 'start_row' => 5, 'row_count' => 3,
    ]);

    expect($output)->toBe(['deleted_rows' => 3, 'start_row' => 5]);
    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), ':batchUpdate')
        && $request['requests'][0]['deleteDimension']['range'] === ['sheetId' => 42, 'dimension' => 'ROWS', 'startIndex' => 4, 'endIndex' => 7]);
});

it('refuses to delete rows from a tab that does not exist', function (): void {
    Http::fake(['sheets.googleapis.com/*' => Http::response(['sheets' => [['properties' => ['sheetId' => 0, 'title' => 'Sheet1']]]])]);

    runGoogleSheetsNode('google_sheets_delete_rows', ['spreadsheet_id' => 'sheet1', 'range' => 'Nope', 'start_row' => 2]);
})->throws(RuntimeException::class, 'no tab named "Nope"');

it('looks up rows by a column value, ignoring case and reporting sheet row numbers', function (): void {
    Http::fake(['sheets.googleapis.com/*' => Http::response(['values' => [
        ['Name', 'Email'],
        ['Ada', 'ADA@example.com'],
        ['Bob', 'bob@example.com'],
        ['Ada 2', 'ada@example.com'],
    ]])]);

    $output = runGoogleSheetsNode('google_sheets_lookup_rows', [
        'spreadsheet_id' => 'sheet1', 'range' => 'Sheet1', 'column' => 'Email', 'value' => 'ada@example.com',
    ]);

    expect($output['count'])->toBe(2)
        ->and($output['rows'][0])->toBe(['_row' => 2, 'Name' => 'Ada', 'Email' => 'ADA@example.com'])
        ->and($output['rows'][1]['_row'])->toBe(4);
});

it('reports when the lookup column does not exist', function (): void {
    Http::fake(['sheets.googleapis.com/*' => Http::response(['values' => [['Name'], ['Ada']]])]);

    $output = runGoogleSheetsNode('google_sheets_lookup_rows', [
        'spreadsheet_id' => 'sheet1', 'range' => 'Sheet1', 'column' => 'Email', 'value' => 'x',
    ]);

    expect($output)->toBe(['rows' => [], 'count' => 0, 'column_found' => false]);
});

it('stops a lookup at the max results', function (): void {
    Http::fake(['sheets.googleapis.com/*' => Http::response(['values' => [['K'], ['a'], ['a'], ['a']]])]);

    $output = runGoogleSheetsNode('google_sheets_lookup_rows', [
        'spreadsheet_id' => 'sheet1', 'range' => 'Sheet1', 'column' => 'K', 'value' => 'a', 'max_results' => 2,
    ]);

    expect($output['count'])->toBe(2);
});

it('registers the row change reader', function (): void {
    expect(resolve(NodeRegistry::class)->has('google_sheets_list_updated_rows'))->toBeTrue();
});

it('keeps only the last rows of a big sheet for the new row trigger, so rows at the bottom are seen', function (): void {
    config(['triggers.poll_max_items' => 2]);
    $values = [['Name']];

    foreach (range(1, 10) as $number) {
        $values[] = ["row {$number}"];
    }

    $items = resolve(GoogleSheetsGetValuesNode::class)->triggerItems(['range' => 'Sheet1!A1:A11', 'values' => $values], []);

    expect(array_column($items, '_row'))->toBe([10, 11])
        ->and($items[1]['Name'])->toBe('row 10');
});

it('keeps every row of a small sheet', function (): void {
    $items = resolve(GoogleSheetsGetValuesNode::class)->triggerItems(['values' => [['A'], ['x'], ['y']]], []);

    expect(array_column($items, '_row'))->toBe([2, 3]);
});

it('versions each row by its cells', function (): void {
    Http::fake(['sheets.googleapis.com/*' => Http::response(['range' => 'Sheet1!A1:B3', 'values' => [['Name', 'Qty'], ['a', '1'], ['b', '2']]])]);

    $rows = runGoogleSheetsNode('google_sheets_list_updated_rows', ['spreadsheet_id' => 's1', 'range' => 'Sheet1'])['rows'];

    expect($rows)->toHaveCount(2)
        ->and($rows[0])->toMatchArray(['_row' => 2, 'Name' => 'a', 'Qty' => '1'])
        ->and($rows[0]['_version'])->toHaveLength(12)
        ->and($rows[0]['_version'])->not->toBe($rows[1]['_version']);
});

it('triggers again when a cell in a row changes, and not when it does not', function (): void {
    $node = resolve(GoogleSheetsListUpdatedRowsNode::class);
    $row = fn (): array => runGoogleSheetsNode('google_sheets_list_updated_rows', ['spreadsheet_id' => 's1', 'range' => 'Sheet1'])['rows'][0];

    Http::fake(['sheets.googleapis.com/*' => Http::sequence()
        ->push(['values' => [['Name', 'Qty'], ['a', '1']]])
        ->push(['values' => [['Name', 'Qty'], ['a', '1']]])
        ->push(['values' => [['Name', 'Qty'], ['a', '5']]])]);

    [$first, $same, $edited] = [$row(), $row(), $row()];

    expect($node->triggerItemId($first))->toBe($node->triggerItemId($same))
        ->and($node->triggerItemId($edited))->not->toBe($node->triggerItemId($first))
        ->and($node->triggerItemId($edited))->toStartWith('2:')
        ->and($node->triggerName())->toBe('Google Sheets: Row added or updated');
});

it('caps the rows a poll acts on at the tail of the sheet', function (): void {
    config(['triggers.poll_max_items' => 3]);
    $rows = array_map(fn (int $number): array => ['_row' => $number, '_version' => 'v'], range(2, 20));

    expect(array_column(resolve(GoogleSheetsListUpdatedRowsNode::class)->triggerItems(['rows' => $rows], []), '_row'))->toBe([18, 19, 20]);
});
