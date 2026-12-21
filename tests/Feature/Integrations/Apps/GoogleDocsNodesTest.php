<?php

declare(strict_types=1);

use App\Contracts\Integrations\SupportsTriggerMode;
use App\Data\Integrations\NodeContext;
use App\Exceptions\Integrations\ConnectorFailed;
use App\Models\Integrations\Connector;
use App\Models\Integrations\ConnectorCredential;
use App\Models\Workspaces\Workspace;
use App\Services\Integrations\Apps\GoogleDocs\Nodes\GoogleDocsAppendTextNode;
use App\Services\Integrations\Apps\GoogleDocs\Nodes\GoogleDocsCreateDocumentNode;
use App\Services\Integrations\Apps\GoogleDocs\Nodes\GoogleDocsGetDocumentNode;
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
        'connector_id' => Connector::query()->where('key', 'google_docs')->sole()->id,
        'name' => 'Main',
        'data' => ['access_token' => 'ya29-test'],
    ]);
});

/**
 * Run a Google Docs node with the workspace's connected account.
 *
 * @param  array<string, mixed>  $config
 *
 * @return array<string, mixed>
 */
function runGoogleDocsNode(string $type, array $config = []): array
{
    return resolve(NodeRegistry::class)->resolve($type)->execute(new NodeContext(test()->workspace->id), $config);
}

it('registers every google docs node under its own type string', function (): void {
    $registry = resolve(NodeRegistry::class);

    $types = [
        'google_docs_create_document' => GoogleDocsCreateDocumentNode::class,
        'google_docs_get_document' => GoogleDocsGetDocumentNode::class,
        'google_docs_append_text' => GoogleDocsAppendTextNode::class,
    ];

    foreach ($types as $type => $class) {
        expect($registry->has($type))->toBeTrue();
        $node = $registry->resolve($type);
        expect($node)->toBeInstanceOf($class)
            ->and(AsNode::of($node::class)?->category)->toBe('google_docs');
    }
});

it('creates a document with a title', function (): void {
    Http::fake(['docs.googleapis.com/*' => Http::response(['documentId' => 'd1', 'title' => 'My Doc'])]);

    $output = runGoogleDocsNode('google_docs_create_document', ['title' => 'My Doc']);

    expect($output)->toBe(['documentId' => 'd1', 'title' => 'My Doc']);
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/v1/documents') && $request['title'] === 'My Doc' && $request->hasHeader('Authorization', 'Bearer ya29-test'));
});

it('gets a document by id', function (): void {
    Http::fake(['docs.googleapis.com/*' => Http::response(['documentId' => 'd1'])]);

    $output = runGoogleDocsNode('google_docs_get_document', ['document_id' => 'd1']);

    expect($output)->toBe(['documentId' => 'd1']);
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/v1/documents/d1'));
});

it('appends text via a batchUpdate insertText request', function (): void {
    Http::fake(['docs.googleapis.com/*' => Http::response(['documentId' => 'd1'])]);

    runGoogleDocsNode('google_docs_append_text', ['document_id' => 'd1', 'text' => 'Hello']);

    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/v1/documents/d1:batchUpdate')
        && $request['requests'][0]['insertText']['text'] === 'Hello');
});

it('throws when docs answers a non-2xx status', function (): void {
    Http::fake(['docs.googleapis.com/*' => Http::response(['error' => ['message' => 'Requested entity was not found.']], 404)]);

    expect(fn (): array => runGoogleDocsNode('google_docs_get_document', ['document_id' => 'missing']))
        ->toThrow(RuntimeException::class, 'Requested entity was not found.');
});

it('throws when no account is connected', function (): void {
    $this->credential->delete();

    expect(fn (): array => runGoogleDocsNode('google_docs_get_document', ['document_id' => 'd1']))->toThrow(ConnectorFailed::class);
});

it('registers the read text and replace text nodes', function (): void {
    expect(resolve(NodeRegistry::class)->has('google_docs_read_text'))->toBeTrue()
        ->and(resolve(NodeRegistry::class)->has('google_docs_replace_text'))->toBeTrue();
});

it('creates a document that already holds its starting text', function (): void {
    Http::fake([
        'docs.googleapis.com/v1/documents' => Http::response(['documentId' => 'doc1', 'title' => 'Notes']),
        'docs.googleapis.com/*' => Http::response(['documentId' => 'doc1']),
    ]);

    $output = runGoogleDocsNode('google_docs_create_document', ['title' => 'Notes', 'content' => 'Agenda']);

    expect($output['documentId'])->toBe('doc1');
    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/documents/doc1:batchUpdate')
        && $request['requests'][0]['insertText'] === ['location' => ['index' => 1], 'text' => 'Agenda']);
});

it('creates an empty document with a single request', function (): void {
    Http::fake(['docs.googleapis.com/*' => Http::response(['documentId' => 'doc2'])]);

    runGoogleDocsNode('google_docs_create_document', ['title' => 'Blank']);

    Http::assertSentCount(1);
});

it('reads a document as plain text with its tables flattened', function (): void {
    Http::fake(['docs.googleapis.com/*' => Http::response([
        'documentId' => 'doc1',
        'title' => 'Plan',
        'body' => ['content' => [
            ['paragraph' => ['elements' => [['textRun' => ['content' => "Intro\n"]]]]],
            ['table' => ['tableRows' => [
                ['tableCells' => [
                    ['content' => [['paragraph' => ['elements' => [['textRun' => ['content' => "Name\n"]]]]]]],
                    ['content' => [['paragraph' => ['elements' => [['textRun' => ['content' => "Role\n"]]]]]]],
                ]],
            ]]],
            ['sectionBreak' => []],
            ['paragraph' => ['elements' => [['textRun' => ['content' => "End\n"]], ['inlineObjectElement' => []]]]],
        ]],
    ])]);

    $output = runGoogleDocsNode('google_docs_read_text', ['document_id' => 'doc1']);

    expect($output)->toBe(['document_id' => 'doc1', 'title' => 'Plan', 'revision_id' => null, 'text' => "Intro\nName\tRole\nEnd\n", 'truncated' => false]);
});

it('replaces every placeholder and adds up what changed', function (): void {
    Http::fake(['docs.googleapis.com/*' => Http::response([
        'documentId' => 'doc1',
        'replies' => [['replaceAllText' => ['occurrencesChanged' => 2]], ['replaceAllText' => []]],
    ])]);

    $output = runGoogleDocsNode('google_docs_replace_text', [
        'document_id' => 'doc1', 'replacements' => ['{{name}}' => 'Ada', '{{date}}' => '1 Jan', '' => 'ignored'], 'match_case' => false,
    ]);

    expect($output)->toBe(['document_id' => 'doc1', 'occurrences_changed' => 2]);
    Http::assertSent(fn (Request $request): bool => count($request['requests']) === 2
        && $request['requests'][0]['replaceAllText'] === ['containsText' => ['text' => '{{name}}', 'matchCase' => false], 'replaceText' => 'Ada']);
});

it('refuses a replace with nothing to replace', function (): void {
    Http::fake();

    runGoogleDocsNode('google_docs_replace_text', ['document_id' => 'doc1', 'replacements' => []]);
})->throws(InvalidArgumentException::class, 'at least one text');

it('triggers on each revision of a document, with its text', function (): void {
    Http::fake(['docs.googleapis.com/*' => Http::response([
        'documentId' => 'doc1', 'title' => 'Plan', 'revisionId' => 'rev-7',
        'body' => ['content' => [['paragraph' => ['elements' => [['textRun' => ['content' => "Hello\n"]]]]]]],
    ])]);
    $node = resolve(NodeRegistry::class)->resolve('google_docs_read_text');
    assert($node instanceof SupportsTriggerMode);

    $output = $node->execute(new NodeContext($this->workspace->id), ['document_id' => 'doc1']);
    $items = $node->triggerItems($output, []);

    expect($output['revision_id'])->toBe('rev-7')
        ->and($items)->toHaveCount(1)
        ->and($items[0]['text'])->toBe("Hello\n")
        ->and($node->triggerItemId($items[0]))->toBe('doc1:rev-7')
        ->and($node->triggerName())->toBe('Google Docs: Document updated');
});

it('has nothing to trigger on for a document without a revision', function (): void {
    $node = resolve(NodeRegistry::class)->resolve('google_docs_read_text');
    assert($node instanceof SupportsTriggerMode);

    expect($node->triggerItems(['document_id' => 'doc1', 'revision_id' => null], []))->toBe([]);
});
