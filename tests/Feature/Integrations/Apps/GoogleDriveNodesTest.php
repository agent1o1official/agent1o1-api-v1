<?php

declare(strict_types=1);

use App\Contracts\Integrations\SupportsTriggerMode;
use App\Data\Integrations\NodeContext;
use App\Exceptions\Integrations\ConnectorFailed;
use App\Models\Integrations\Connector;
use App\Models\Integrations\ConnectorCredential;
use App\Models\Workspaces\Workspace;
use App\Services\Integrations\Apps\GoogleDrive\Nodes\GoogleDriveDeleteFileNode;
use App\Services\Integrations\Apps\GoogleDrive\Nodes\GoogleDriveGetFileNode;
use App\Services\Integrations\Apps\GoogleDrive\Nodes\GoogleDriveListFilesNode;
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
        'connector_id' => Connector::query()->where('key', 'google_drive')->sole()->id,
        'name' => 'Main',
        'data' => ['access_token' => 'ya29-test'],
    ]);
});

/**
 * Run a Google Drive node with the workspace's connected account.
 *
 * @param  array<string, mixed>  $config
 *
 * @return array<string, mixed>
 */
function runGoogleDriveNode(string $type, array $config = []): array
{
    return resolve(NodeRegistry::class)->resolve($type)->execute(new NodeContext(test()->workspace->id), $config);
}

/** Get a Google Drive node that can also run as a trigger. */
function googleDriveTrigger(string $type): SupportsTriggerMode
{
    $node = resolve(NodeRegistry::class)->resolve($type);
    assert($node instanceof SupportsTriggerMode);

    return $node;
}

it('registers every google drive node under its own type string', function (): void {
    $registry = resolve(NodeRegistry::class);

    $types = [
        'google_drive_list_files' => GoogleDriveListFilesNode::class,
        'google_drive_get_file' => GoogleDriveGetFileNode::class,
        'google_drive_delete_file' => GoogleDriveDeleteFileNode::class,
    ];

    foreach ($types as $type => $class) {
        expect($registry->has($type))->toBeTrue();
        $node = $registry->resolve($type);
        expect($node)->toBeInstanceOf($class)
            ->and(AsNode::of($node::class)?->category)->toBe('google_drive');
    }
});

it('lists files with the query and page_size as query params', function (): void {
    Http::fake(['www.googleapis.com/drive/*' => Http::response(['files' => []])]);

    $node = resolve(NodeRegistry::class)->resolve('google_drive_list_files');

    $node->execute(new NodeContext(test()->workspace->id), ['query' => "name contains 'report'", 'page_size' => 5]);

    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/drive/v3/files')
        && $request['q'] === "(name contains 'report') and trashed = false"
        && $request['pageSize'] == 5);
});

it('gets a file by id', function (): void {
    Http::fake(['www.googleapis.com/drive/*' => Http::response(['id' => 'f1', 'name' => 'report.pdf'])]);

    $node = resolve(NodeRegistry::class)->resolve('google_drive_get_file');

    $output = $node->execute(new NodeContext(test()->workspace->id), ['file_id' => 'f1']);

    expect($output)->toBe(['id' => 'f1', 'name' => 'report.pdf']);
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/drive/v3/files/f1'));
});

it('deletes a file by id', function (): void {
    Http::fake(['www.googleapis.com/drive/*' => Http::response('', 204)]);

    $node = resolve(NodeRegistry::class)->resolve('google_drive_delete_file');

    $output = $node->execute(new NodeContext(test()->workspace->id), ['file_id' => 'f1']);

    expect($output)->toBe([]);
    Http::assertSent(fn (Request $request): bool => $request->method() === 'DELETE' && str_contains($request->url(), '/drive/v3/files/f1'));
});

it('throws when drive answers a non-2xx status', function (): void {
    Http::fake(['www.googleapis.com/drive/*' => Http::response(['error' => ['message' => 'File not found']], 404)]);

    $node = resolve(NodeRegistry::class)->resolve('google_drive_get_file');

    expect(fn (): array => $node->execute(new NodeContext(test()->workspace->id), ['file_id' => 'missing']))
        ->toThrow(RuntimeException::class, 'File not found');
});

it('throws when no account is connected', function (): void {
    $this->credential->delete();

    expect(fn (): array => runGoogleDriveNode('google_drive_list_files'))->toThrow(ConnectorFailed::class);
});

it('registers the drive write nodes', function (): void {
    foreach (['create_folder', 'upload_file', 'copy_file', 'move_file', 'rename_file', 'share_file'] as $suffix) {
        expect(resolve(NodeRegistry::class)->has("google_drive_{$suffix}"))->toBeTrue();
    }
});

it('creates a folder inside a parent folder', function (): void {
    Http::fake(['www.googleapis.com/drive/*' => Http::response(['id' => 'f1', 'name' => 'Invoices'])]);

    $output = runGoogleDriveNode('google_drive_create_folder', ['name' => 'Invoices', 'parent_id' => 'root1']);

    expect($output['id'])->toBe('f1');
    Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
        && str_contains($request->url(), '/drive/v3/files?supportsAllDrives=true')
        && $request['mimeType'] === 'application/vnd.google-apps.folder'
        && $request['parents'] === ['root1']);
});

it('creates a folder in My Drive when no parent is set', function (): void {
    Http::fake(['www.googleapis.com/drive/*' => Http::response(['id' => 'f2'])]);

    runGoogleDriveNode('google_drive_create_folder', ['name' => 'Top']);

    Http::assertSent(fn (Request $request): bool => ! isset($request['parents']));
});

it('uploads text content as a multipart file with its metadata', function (): void {
    Http::fake(['www.googleapis.com/upload/*' => Http::response(['id' => 'u1', 'name' => 'a.csv'])]);

    $output = runGoogleDriveNode('google_drive_upload_file', [
        'name' => 'a.csv', 'content' => "x,y\n1,2", 'mime_type' => 'text/csv', 'parent_id' => 'dir1',
    ]);

    expect($output['id'])->toBe('u1');
    Http::assertSent(function (Request $request): bool {
        $body = $request->body();

        return str_contains($request->url(), '/upload/drive/v3/files?uploadType=multipart')
            && str_starts_with($request->header('Content-Type')[0], 'multipart/related; boundary=')
            && str_contains($body, '"name":"a.csv"')
            && str_contains($body, '"parents":["dir1"]')
            && str_contains($body, "Content-Type: text/csv\r\n\r\nx,y\n1,2");
    });
});

it('copies a file with no body fields as an empty json object', function (): void {
    Http::fake(['www.googleapis.com/drive/*' => Http::response(['id' => 'c1'])]);

    runGoogleDriveNode('google_drive_copy_file', ['file_id' => 'src']);

    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/files/src/copy') && $request->body() === '{}');
});

it('copies a file under a new name into a folder', function (): void {
    Http::fake(['www.googleapis.com/drive/*' => Http::response(['id' => 'c2'])]);

    runGoogleDriveNode('google_drive_copy_file', ['file_id' => 'src', 'name' => 'Contract', 'parent_id' => 'dir1']);

    Http::assertSent(fn (Request $request): bool => $request['name'] === 'Contract' && $request['parents'] === ['dir1']);
});

it('moves a file by swapping its current parents for the destination', function (): void {
    Http::fake([
        'www.googleapis.com/drive/v3/files/doc1?fields=*' => Http::response(['parents' => ['old1', 'old2']]),
        'www.googleapis.com/drive/*' => Http::response(['id' => 'doc1', 'parents' => ['new1']]),
    ]);

    runGoogleDriveNode('google_drive_move_file', ['file_id' => 'doc1', 'destination_id' => 'new1']);

    Http::assertSent(fn (Request $request): bool => $request->method() === 'PATCH'
        && str_contains($request->url(), 'addParents=new1')
        && str_contains($request->url(), 'removeParents=old1%2Cold2'));
});

it('renames a file and leaves the description alone when none is given', function (): void {
    Http::fake(['www.googleapis.com/drive/*' => Http::response(['id' => 'doc1', 'name' => 'Final'])]);

    runGoogleDriveNode('google_drive_rename_file', ['file_id' => 'doc1', 'name' => 'Final']);

    Http::assertSent(fn (Request $request): bool => $request->method() === 'PATCH' && $request->data() === ['name' => 'Final']);
});

it('shares a file with one person and emails them', function (): void {
    Http::fake(['www.googleapis.com/drive/*' => Http::response(['id' => 'perm1'])]);

    runGoogleDriveNode('google_drive_share_file', [
        'file_id' => 'doc1', 'type' => 'user', 'email' => 'ada@example.com', 'role' => 'writer', 'send_notification' => true, 'message' => 'Take a look',
    ]);

    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/files/doc1/permissions?')
        && str_contains($request->url(), 'sendNotificationEmail=true')
        && str_contains($request->url(), 'emailMessage=Take+a+look')
        && $request->data() === ['type' => 'user', 'role' => 'writer', 'emailAddress' => 'ada@example.com']);
});

it('shares a file with anyone who has the link, without an email address or notification', function (): void {
    Http::fake(['www.googleapis.com/drive/*' => Http::response(['id' => 'perm2'])]);

    runGoogleDriveNode('google_drive_share_file', ['file_id' => 'doc1', 'type' => 'anyone', 'role' => 'reader']);

    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'sendNotificationEmail=false')
        && $request->data() === ['type' => 'anyone', 'role' => 'reader']);
});

it('refuses to share with a person without an email address', function (): void {
    Http::fake();

    runGoogleDriveNode('google_drive_share_file', ['file_id' => 'doc1', 'type' => 'user', 'role' => 'reader']);
})->throws(InvalidArgumentException::class, 'enter the email address');

it('surfaces a drive api error message', function (): void {
    Http::fake(['www.googleapis.com/drive/*' => Http::response(['error' => ['message' => 'File not found']], 404)]);

    runGoogleDriveNode('google_drive_rename_file', ['file_id' => 'nope', 'name' => 'x']);
})->throws(RuntimeException::class, 'File not found');

it('lists newest files first with the fields a flow needs, and leaves out the trash', function (): void {
    Http::fake(['www.googleapis.com/drive/*' => Http::response(['files' => []])]);

    runGoogleDriveNode('google_drive_list_files');

    Http::assertSent(fn (Request $request): bool => $request['q'] === 'trashed = false'
        && $request['orderBy'] === 'createdTime desc'
        && str_contains($request['fields'], 'createdTime')
        && str_contains($request['fields'], 'webViewLink')
        && $request['supportsAllDrives'] === 'true');
});

it('narrows a file list to a folder and a type, grouping the users own query', function (): void {
    Http::fake(['www.googleapis.com/drive/*' => Http::response(['files' => []])]);

    runGoogleDriveNode('google_drive_list_files', [
        'query' => "name contains 'a' or name contains 'b'", 'folder_id' => "dir'1", 'file_type' => 'application/vnd.google-apps.spreadsheet',
    ]);

    Http::assertSent(fn (Request $request): bool => $request['q'] === "(name contains 'a' or name contains 'b') and 'dir\\'1' in parents and mimeType = 'application/vnd.google-apps.spreadsheet' and trashed = false");
});

it('matches every image type with a prefix filter', function (): void {
    Http::fake(['www.googleapis.com/drive/*' => Http::response(['files' => []])]);

    runGoogleDriveNode('google_drive_list_files', ['file_type' => 'image/*']);

    Http::assertSent(fn (Request $request): bool => str_contains($request['q'], "mimeType contains 'image/'"));
});

it('keeps trashed files out unless asked, and respects a query about the trash', function (): void {
    Http::fake(['www.googleapis.com/drive/*' => Http::response(['files' => []])]);
    $node = resolve(NodeRegistry::class)->resolve('google_drive_list_files');

    $node->execute(new NodeContext(test()->workspace->id), ['include_trashed' => true]);
    $node->execute(new NodeContext(test()->workspace->id), ['query' => 'trashed = true']);

    Http::assertSent(fn (Request $request): bool => $request['q'] === '');
    Http::assertSent(fn (Request $request): bool => $request['q'] === 'trashed = true');
});

it('acts as a new file trigger that reads newest first and a wide page', function (): void {
    $node = googleDriveTrigger('google_drive_list_files');

    expect($node->triggerListsNewestFirst())->toBeTrue()
        ->and($node->triggerReadConfig(['page_size' => 5])['page_size'])->toBe(100)
        ->and($node->triggerItems(['files' => [['id' => 'f1'], 'junk']], []))->toHaveCount(1);
});

it('lists files edited recently, most recently changed first', function (): void {
    Http::fake(['www.googleapis.com/drive/*' => Http::response(['files' => []])]);

    runGoogleDriveNode('google_drive_list_updated_files', ['changed_within_minutes' => 30]);

    Http::assertSent(fn (Request $request): bool => $request['orderBy'] === 'modifiedTime desc'
        && preg_match("/^modifiedTime > '[0-9T:+\\-.Z]+' and trashed = false$/", $request['q']) === 1);
});

it('triggers on edits, not on the creation of a file, and once per edit', function (): void {
    $node = googleDriveTrigger('google_drive_list_updated_files');

    $files = $node->triggerItems(['files' => [
        ['id' => 'new', 'createdTime' => '2026-01-01T10:00:00Z', 'modifiedTime' => '2026-01-01T10:00:05Z'],
        ['id' => 'edited', 'createdTime' => '2026-01-01T10:00:00Z', 'modifiedTime' => '2026-01-02T09:00:00Z'],
        ['id' => 'nodates'],
    ]], []);

    expect(array_column($files, 'id'))->toBe(['edited'])
        ->and($node->triggerItemId($files[0]))->toBe('edited:2026-01-02T09:00:00Z')
        ->and($node->triggerName())->toBe('Google Drive: File updated')
        ->and($node->triggerReadConfig([])['changed_within_minutes'])->toBe(360);
});
