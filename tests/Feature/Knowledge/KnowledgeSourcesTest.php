<?php

declare(strict_types=1);

use App\Models\Ai\AiCallEvent;
use App\Models\Auth\User;
use App\Models\Integrations\Connector;
use App\Models\Integrations\ConnectorCredential;
use App\Models\Knowledge\DocumentEmbedding;
use App\Models\Knowledge\KnowledgeSource;
use App\Models\Workspaces\Workspace;
use App\Services\Http\SafeHttp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Http::preventStrayRequests();
    syncSetup('connectors');
    $this->app->instance(SafeHttp::class, new SafeHttp(fn (string $host): array => ['93.184.216.34']));
    config()->set('ai.providers.openai', ['driver' => 'openai', 'key' => 'platform-openai']);
    config()->set('ai.default_for_embeddings', 'openai');
    config()->set('ai.pricing.price_enforcement', 'off');
    $this->workspace = Workspace::factory()->create();
    $this->base = "/api/v1/workspaces/{$this->workspace->id}/knowledge-base/sources";
    Passport::actingAs($this->workspace->owner);
});

/** Fake the embeddings endpoint with a fixed vector per text. */
function fakeEmbeddings(): array
{
    return ['api.openai.com/v1/embeddings' => fn (Request $request) => Http::response([
        'object' => 'list',
        'data' => array_map(fn (int $index): array => ['object' => 'embedding', 'index' => $index, 'embedding' => [0.1, 0.2, 0.3]], array_keys((array) $request['input'])),
        'model' => 'text-embedding-3-small',
        'usage' => ['prompt_tokens' => 10, 'total_tokens' => 10],
    ])];
}

it('syncs a web page, skips it while unchanged, and replaces it when it changes', function (): void {
    Http::fake([...fakeEmbeddings(), 'docs.example.com/*' => Http::sequence()
        ->push('<html><head><title>Refunds</title></head><body><nav>Menu</nav><p>Refunds take 14 days.</p></body></html>', 200, ['Content-Type' => 'text/html'])
        ->push('<html><head><title>Refunds</title></head><body><p>Refunds take 14 days.</p></body></html>', 200, ['Content-Type' => 'text/html'])
        ->push('<html><head><title>Refunds</title></head><body><p>Refunds take 30 days.</p></body></html>', 200, ['Content-Type' => 'text/html'])]);

    $id = $this->postJson($this->base, ['type' => 'url', 'name' => 'Refund page', 'config' => ['url' => 'https://docs.example.com/refunds']])
        ->assertCreated()
        ->json('data.source.id');

    $source = KnowledgeSource::query()->findOrFail($id);
    $chunk = DocumentEmbedding::query()->sole();

    expect($source->only(['status', 'documents_count', 'chunks_count']))->toMatchArray(['documents_count' => 1, 'chunks_count' => 1])
        ->and($source->status->value)->toBe('ready')
        ->and($chunk->only(['source', 'chunk_text', 'knowledge_source_id', 'external_id']))->toBe(['source' => 'Refunds', 'chunk_text' => 'Refunds take 14 days.', 'knowledge_source_id' => $id, 'external_id' => 'page'])
        ->and($chunk->metadata['url'])->toBe('https://docs.example.com/refunds');

    $this->postJson("{$this->base}/{$id}/sync")->assertOk();
    expect(AiCallEvent::query()->count())->toBe(1);

    $this->postJson("{$this->base}/{$id}/sync")->assertOk();
    expect(DocumentEmbedding::query()->sole()->chunk_text)->toBe('Refunds take 30 days.')
        ->and(AiCallEvent::query()->count())->toBe(2);

    $this->deleteJson("{$this->base}/{$id}")->assertNoContent();
    expect(DocumentEmbedding::query()->count())->toBe(0);
});

it('syncs a slack channel as one document per day on the connected account', function (): void {
    ConnectorCredential::query()->create(['workspace_id' => $this->workspace->id, 'connector_id' => Connector::query()->where('key', 'slack')->sole()->id, 'name' => 'Main', 'data' => ['access_token' => 'xoxb-1']]);
    Http::fake([...fakeEmbeddings(), 'slack.com/api/conversations.history*' => Http::response(['ok' => true, 'messages' => [
        ['ts' => (string) now()->subDay()->setTime(9, 0)->getTimestamp(), 'user' => 'U1', 'text' => 'Deploy is done'],
        ['ts' => (string) now()->subDay()->setTime(10, 0)->getTimestamp(), 'user' => 'U2', 'text' => 'Thanks'],
        ['ts' => (string) now()->setTime(8, 0)->getTimestamp(), 'user' => 'U1', 'text' => 'Standup moved', 'subtype' => 'channel_topic'],
        ['ts' => (string) now()->setTime(9, 0)->getTimestamp(), 'user' => 'U1', 'text' => 'Release at 5'],
    ]])]);

    $id = $this->postJson($this->base, ['type' => 'slack', 'name' => 'Engineering', 'config' => ['channel' => 'C123', 'channel_name' => 'eng']])->assertCreated()->json('data.source.id');

    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'conversations.history') && $request->hasHeader('Authorization', 'Bearer xoxb-1'));
    expect(KnowledgeSource::query()->findOrFail($id)->documents_count)->toBe(2)
        ->and(DocumentEmbedding::query()->where('external_id', 'C123:'.now()->subDay()->toDateString())->sole()->chunk_text)->toBe("09:00 U1: Deploy is done\n10:00 U2: Thanks");
    $this->getJson("{$this->base}/{$id}/documents")->assertOk()->assertJsonCount(2, 'data.documents');
});

it('checks a source settings and account, and keeps private sources to their owner', function (): void {
    $this->postJson($this->base, ['type' => 'github', 'name' => 'Repo', 'config' => ['repo' => 'not a repo']])->assertJsonValidationErrors('config.repo');
    $this->postJson($this->base, ['type' => 'github', 'name' => 'Repo', 'config' => ['repo' => 'acme/app']])->assertJsonValidationErrors('credential_id');
    $this->postJson($this->base, ['type' => 'fax', 'name' => 'Fax'])->assertJsonValidationErrors('type');

    $member = User::factory()->create();
    $this->workspace->members()->create(['user_id' => $member->id, 'role' => 'member']);
    Passport::actingAs($member);
    Http::fake([...fakeEmbeddings(), 'docs.example.com/*' => Http::response('Plain notes.', 200, ['Content-Type' => 'text/plain'])]);

    $this->postJson($this->base, ['type' => 'url', 'name' => 'Shared', 'config' => ['url' => 'https://docs.example.com/a']])->assertForbidden();
    $id = $this->postJson($this->base, ['type' => 'url', 'name' => 'Mine', 'private' => true, 'config' => ['url' => 'https://docs.example.com/a']])->assertCreated()->assertJsonPath('data.source.collection', 'personal')->json('data.source.id');

    Passport::actingAs($this->workspace->owner);
    $this->getJson($this->base)->assertOk()->assertJsonCount(0, 'data.sources');
    $this->getJson("{$this->base}/{$id}/documents")->assertNotFound();
});

it('keeps a failed sync on the source with a reason the member can read', function (): void {
    Http::fake(['docs.example.com/*' => Http::response('Gone', 500)]);

    $id = $this->postJson($this->base, ['type' => 'url', 'name' => 'Broken', 'config' => ['url' => 'https://docs.example.com/x']])->assertCreated()->json('data.source.id');

    expect(KnowledgeSource::query()->findOrFail($id)->only(['last_error']))->toBe(['last_error' => 'The page answered with HTTP 500.'])
        ->and(KnowledgeSource::query()->findOrFail($id)->status->value)->toBe('failed');
});

it('carries a gmail source past a full first batch, and only moves its time once every page is read', function (): void {
    config()->set('knowledge.sources.max_documents_per_sync', 2);
    ConnectorCredential::query()->create(['workspace_id' => $this->workspace->id, 'connector_id' => Connector::query()->where('key', 'gmail')->sole()->id, 'name' => 'Main', 'data' => ['access_token' => 'tok'], 'expires_at' => now()->addHour()]);
    Http::fake([...fakeEmbeddings(), 'gmail.googleapis.com/*' => function (Request $request) {
        $path = (string) parse_url($request->url(), PHP_URL_PATH);

        if (str_ends_with($path, '/messages')) {
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

            return isset($query['pageToken']) ? Http::response(['messages' => [['id' => 'm3']]]) : Http::response(['messages' => [['id' => 'm1'], ['id' => 'm2']], 'nextPageToken' => 'page-2']);
        }

        $id = basename($path);

        return Http::response(['id' => $id, 'payload' => ['mimeType' => 'text/plain', 'headers' => [['name' => 'Subject', 'value' => "Mail {$id}"], ['name' => 'From', 'value' => 'a@b.test']], 'body' => ['data' => rtrim(strtr(base64_encode("Body of {$id}"), '+/', '-_'), '=')]]]);
    }]);

    $id = $this->postJson($this->base, ['type' => 'gmail', 'name' => 'Inbox', 'config' => ['query' => 'is:starred']])->assertCreated()->json('data.source.id');
    $source = KnowledgeSource::query()->findOrFail($id);
    expect(json_decode((string) $source->sync_cursor, true)['page'])->toBe('page-2');

    $this->postJson("{$this->base}/{$id}/sync")->assertOk();

    expect(DocumentEmbedding::query()->where('knowledge_source_id', $id)->pluck('external_id')->sort()->values()->all())->toBe(['m1', 'm2', 'm3'])
        ->and($source->refresh()->sync_cursor)->toMatch('/^\d+$/');
});

it('stores a page in another character set as UTF-8, and refuses a file', function (): void {
    Http::fake([...fakeEmbeddings(),
        'docs.example.com/latin' => Http::response("Caf\xE9 hours.", 200, ['Content-Type' => 'text/plain; charset=ISO-8859-1']),
        'docs.example.com/file' => Http::response('%PDF-1.7 binary', 200, ['Content-Type' => 'application/pdf']),
    ]);

    $this->postJson($this->base, ['type' => 'url', 'name' => 'Latin', 'config' => ['url' => 'https://docs.example.com/latin']])->assertCreated();
    expect(DocumentEmbedding::query()->sole()->chunk_text)->toBe('Café hours.');

    $id = $this->postJson($this->base, ['type' => 'url', 'name' => 'File', 'config' => ['url' => 'https://docs.example.com/file']])->assertCreated()->json('data.source.id');
    expect(KnowledgeSource::query()->findOrFail($id)->status->value)->toBe('failed');
});

it('keeps what a personal account reads to its owner, and stops once they leave', function (): void {
    $member = User::factory()->create();
    $this->workspace->members()->create(['user_id' => $member->id, 'role' => 'admin']);
    $credential = ConnectorCredential::query()->create(['workspace_id' => $this->workspace->id, 'connector_id' => Connector::query()->where('key', 'slack')->sole()->id, 'name' => 'Own', 'data' => ['access_token' => 'xoxb-2'], 'scope' => 'personal', 'created_by' => $member->id]);
    Http::fake([...fakeEmbeddings(), 'slack.com/api/conversations.history*' => Http::response(['ok' => true, 'messages' => []])]);

    Passport::actingAs($member);
    $id = $this->postJson($this->base, ['type' => 'slack', 'name' => 'Engineering', 'credential_id' => $credential->id, 'config' => ['channel' => 'C123']])->assertCreated()->json('data.source.id');

    Passport::actingAs($this->workspace->owner);
    $this->patchJson("{$this->base}/{$id}", ['config' => ['channel' => 'C999']])->assertJsonValidationErrors('config');

    $this->workspace->members()->where('user_id', $member->id)->sole()->delete();
    $this->postJson("{$this->base}/{$id}/sync")->assertOk();

    expect(KnowledgeSource::query()->findOrFail($id)->last_error)->toContain('left the workspace');
});

it('says which synced source and document a search result came from', function (): void {
    Http::fake([...fakeEmbeddings(), 'docs.example.com/*' => Http::response('Refunds take 14 days.', 200, ['Content-Type' => 'text/plain'])]);
    $id = $this->postJson($this->base, ['type' => 'url', 'name' => 'Refund page', 'config' => ['url' => 'https://docs.example.com/refunds']])->assertCreated()->json('data.source.id');
    $this->postJson(dirname($this->base), ['text' => 'Shipping is free.', 'source' => 'Shipping'])->assertCreated();

    $results = $this->postJson(dirname($this->base).'/search', ['query' => 'refunds'])->assertOk()->assertJsonCount(2, 'data.results')->json('data.results');

    expect($results[0]['knowledge_source'])->toBe(['id' => $id, 'name' => 'Refund page', 'type' => 'url'])
        ->and($results[0]['external_id'])->toBe('page')
        ->and($results[1]['source'])->toBe('Shipping')
        ->and($results[1]['knowledge_source'])->toBeNull();
});

it('starts a source over on another account once its own is removed, and refuses an account the member cannot use', function (): void {
    $slack = Connector::query()->where('key', 'slack')->sole()->id;
    $account = fn (string $name, string $token, array $more = []): ConnectorCredential => ConnectorCredential::query()->create(['workspace_id' => $this->workspace->id, 'connector_id' => $slack, 'name' => $name, 'data' => ['access_token' => $token], ...$more]);
    $old = $account('Old', 'xoxb-old');
    Http::fake([...fakeEmbeddings(), 'slack.com/api/conversations.history*' => fn (Request $request) => Http::response(['ok' => true, 'messages' => [
        ['ts' => (string) now()->subDay()->setTime(9, 0)->getTimestamp(), 'user' => 'U1', 'text' => $request->hasHeader('Authorization', 'Bearer xoxb-new') ? 'From the new account' : 'From the old account'],
    ]])]);
    $id = $this->postJson($this->base, ['type' => 'slack', 'name' => 'Engineering', 'config' => ['channel' => 'C123']])->assertCreated()->json('data.source.id');
    $old->delete();
    KnowledgeSource::query()->whereKey($id)->update(['connector_credential_id' => null]);

    $other = User::factory()->create();
    $this->workspace->members()->create(['user_id' => $other->id, 'role' => 'admin']);
    $personal = $account('Theirs', 'xoxb-theirs', ['scope' => 'personal', 'created_by' => $other->id]);
    $this->patchJson("{$this->base}/{$id}", ['credential_id' => $personal->id])->assertJsonValidationErrors('credential_id');

    $new = $account('New', 'xoxb-new');
    $this->patchJson("{$this->base}/{$id}", ['credential_id' => $new->id])->assertOk()
        ->assertJsonPath('data.source.credential_id', $new->id)
        ->assertJsonPath('data.source.account', 'New');

    expect(DocumentEmbedding::query()->sole()->chunk_text)->toContain('From the new account')
        ->and(KnowledgeSource::query()->findOrFail($id)->status->value)->toBe('ready');
});
