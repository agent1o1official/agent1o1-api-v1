<?php

declare(strict_types=1);

use App\Data\Integrations\NodeContext;
use App\Jobs\Knowledge\IngestKnowledgeJob;
use App\Models\Ai\AiCallEvent;
use App\Models\Ai\ModelCatalog;
use App\Models\Auth\User;
use App\Models\Billing\CreditTransaction;
use App\Models\Knowledge\DocumentEmbedding;
use App\Models\Workspaces\Workspace;
use App\Services\Integrations\Registry\NodeRegistry;
use App\Services\Knowledge\KnowledgeBase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Http::preventStrayRequests();
    config()->set('ai.providers.openai', ['driver' => 'openai', 'key' => 'platform-openai']);
    config()->set('ai.default_for_embeddings', 'openai');
    config()->set('ai.pricing.price_enforcement', 'off');
    Http::fake(['api.openai.com/v1/embeddings' => fn (Request $request) => Http::response([
        'object' => 'list',
        'data' => array_map(fn (string $text, int $index): array => ['object' => 'embedding', 'index' => $index, 'embedding' => [
            str_contains(mb_strtolower($text), 'refund') ? 1.0 : 0.0,
            str_contains(mb_strtolower($text), 'shipping') ? 1.0 : 0.0,
            0.1,
        ]], (array) $request['input'], array_keys((array) $request['input'])),
        'model' => 'text-embedding-3-small',
        'usage' => ['prompt_tokens' => 4000, 'total_tokens' => 4000],
    ])]);
    $this->workspace = Workspace::factory()->create();
    $this->base = "/api/v1/workspaces/{$this->workspace->id}/knowledge-base";
    Passport::actingAs($this->workspace->owner);
});

/** Add a member with a role and sign in as them. */
function knowledgeMember(Workspace $workspace, string $role = 'member'): User
{
    $member = User::factory()->create();
    $workspace->members()->create(['user_id' => $member->id, 'role' => $role]);
    Passport::actingAs($member);

    return $member;
}

it('adds a document as chunks, charges the embedding once, and replaces it when added again', function (): void {
    $this->postJson($this->base, ['text' => "Refunds are paid within 14 days.\n\nAsk support for a refund.", 'source' => 'Refund policy'])
        ->assertCreated()
        ->assertJsonPath('data.chunks_count', 1)
        ->assertJsonPath('data.chunks.0.dimensions', 3)
        ->assertJsonMissingPath('data.chunks.0.embedding');

    $this->postJson($this->base, ['text' => 'Refunds are paid within 30 days.', 'source' => 'Refund policy'])->assertCreated();

    expect(DocumentEmbedding::query()->sole()->chunk_text)->toBe('Refunds are paid within 30 days.')
        ->and(AiCallEvent::query()->where('kind', 'embeddings')->count())->toBe(2)
        ->and(CreditTransaction::query()->pluck('reason')->all())->toBe(['Knowledge ingestion (Refund policy)', 'Knowledge ingestion (Refund policy)']);
});

it('finds documents by meaning and words, keeps private ones to their owner, and does not charge a search', function (): void {
    $this->postJson($this->base, ['text' => 'Refunds are paid within 14 days.', 'source' => 'Refund policy'])->assertCreated();
    $this->postJson($this->base, ['text' => 'Shipping takes three days.', 'source' => 'Shipping'])->assertCreated();
    knowledgeMember($this->workspace);
    $this->postJson($this->base, ['text' => 'My own refund notes.', 'source' => 'Notes', 'private' => true])->assertCreated();
    $charges = CreditTransaction::query()->count();

    $this->postJson("{$this->base}/search", ['query' => 'how do refunds work'])
        ->assertOk()
        ->assertJsonPath('data.results.0.source', 'Refund policy')
        ->assertJsonCount(2, 'data.results');

    Passport::actingAs($this->workspace->owner);
    $this->postJson("{$this->base}/search", ['query' => 'refund'])->assertOk()->assertJsonMissing(['source' => 'Notes']);
    expect(CreditTransaction::query()->count())->toBe($charges);
});

it('lets a member keep private knowledge but not change the shared base', function (): void {
    knowledgeMember($this->workspace);

    $this->postJson($this->base, ['text' => 'Shared text.', 'source' => 'Shared'])->assertForbidden();
    $this->postJson($this->base, ['text' => 'Shipping notes.', 'source' => 'Mine', 'private' => true])->assertCreated()->assertJsonPath('data.chunks.0.collection', 'personal');
    $this->getJson("{$this->base}/collections")->assertOk()->assertJsonPath('data.collections.0', ['collection' => 'personal', 'private' => true, 'chunks_count' => 1]);
    $this->getJson("{$this->base}/document?source=Mine")->assertOk()->assertJsonPath('data.text', 'Shipping notes.');
    $this->deleteJson("{$this->base}/document?source=Mine&private=1")->assertOk()->assertJsonPath('data.deleted_count', 1);
});

it('queues a long document, and refuses empty or non text content', function (): void {
    Queue::fake();
    config()->set('knowledge.sync_ingest_max_characters', 10);

    $this->postJson($this->base, ['text' => 'A long refund policy text.', 'source' => 'Long'])->assertStatus(202)->assertJsonPath('data.queued', true);
    Queue::assertPushed(IngestKnowledgeJob::class, fn (IngestKnowledgeJob $job): bool => $job->source === 'Long');

    $this->postJson($this->base, ['text' => "   \n "])->assertJsonValidationErrors('text');
    $this->postJson($this->base, ['text' => 'x', 'collection' => 'artifacts:files'])->assertJsonValidationErrors('collection');
});

it('saves to and searches the knowledge base from workflow steps, and answers from it with sources', function (): void {
    config()->set('ai.providers.anthropic', ['driver' => 'anthropic', 'key' => 'platform-anthropic']);
    $model = ModelCatalog::query()->create(['slug' => 'claude', 'display_name' => 'Claude', 'brand' => 'anthropic', 'is_active' => true]);
    $model->routes()->create(['execution_provider' => 'anthropic', 'execution_model_id' => 'claude-x', 'priority' => 0, 'is_enabled' => true]);
    Http::fake(['api.anthropic.com/*' => Http::response([
        'id' => 'msg_1', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-x',
        'content' => [['type' => 'text', 'text' => '{"answered": true, "answer": "Within 14 days.", "used": [1]}']],
        'stop_reason' => 'end_turn', 'usage' => ['input_tokens' => 50, 'output_tokens' => 10],
    ])]);
    $context = new NodeContext($this->workspace->id, $this->workspace->owner_id, runId: (string) str()->uuid());
    $nodes = resolve(NodeRegistry::class);

    expect($nodes->resolve('knowledge_save')->execute($context, ['text' => 'Refunds are paid within 14 days.', 'source' => 'Refund policy']))->toBe(['source' => 'Refund policy', 'collection' => 'workflows', 'chunks' => 1]);

    $found = $nodes->resolve('knowledge_search')->execute($context, ['query' => 'refund']);
    $answer = $nodes->resolve('ai_answer')->execute($context, ['question' => 'How fast are refunds?', 'model_catalog_slug' => 'claude']);

    expect($found)->toMatchArray(['count' => 1, 'found' => true, 'result' => 'found'])
        ->and($found['context'])->toContain('Refunds are paid within 14 days.')
        ->and($answer)->toMatchArray(['answer' => 'Within 14 days.', 'found' => true, 'result' => 'answered'])
        ->and($answer['sources'][0]['label'])->toBe('Refund policy');
});

it('reads one document, never one joined from private and shared copies or emails that share a subject', function (): void {
    $this->postJson($this->base, ['text' => 'Shared copy.', 'source' => 'Notes'])->assertCreated();
    knowledgeMember($this->workspace);
    $this->postJson($this->base, ['text' => 'My private copy.', 'source' => 'Notes', 'private' => true])->assertCreated();

    $this->getJson("{$this->base}/document?source=Notes&private=1")->assertOk()->assertJsonPath('data.text', 'My private copy.');
    $this->getJson("{$this->base}/document?source=Notes&private=0")->assertOk()->assertJsonPath('data.text', 'Shared copy.');
    $this->getJson("{$this->base}/document?source=Notes")->assertOk()->assertJsonPath('data.text', 'Shared copy.');

    $knowledge = resolve(KnowledgeBase::class);
    $knowledge->ingest($this->workspace, 'First email.', 'Quote?', 'inbox', externalId: 'msg-1');
    $knowledge->ingest($this->workspace, 'Second email.', 'Quote?', 'inbox', externalId: 'msg-2');

    Passport::actingAs($this->workspace->owner);
    $this->getJson("{$this->base}/document?source=Quote%3F&collection=inbox&external_id=msg-2")->assertOk()->assertJsonPath('data.text', 'Second email.');
    $this->getJson("{$this->base}/document?source=Quote%3F&collection=inbox")->assertOk()->assertJsonPath('data.text', 'First email.');
    $this->getJson("{$this->base}?collection=inbox")->assertOk()->assertJsonPath('data.*.external_id', ['msg-1', 'msg-2']);
});

it('drops the NUL bytes PostgreSQL refuses to store', function (): void {
    $this->postJson($this->base, ['text' => "Refunds\0 are paid.", 'source' => 'Policy'])->assertCreated();

    expect(DocumentEmbedding::query()->sole()->chunk_text)->toBe('Refunds are paid.');
});

it('removes a collection\'s shared chunks or the member\'s own, never the other kind', function (): void {
    $chunk = fn (?string $ownerId, string $collection = 'policies'): DocumentEmbedding => DocumentEmbedding::query()->create(['workspace_id' => $this->workspace->id, 'owner_id' => $ownerId, 'collection' => $collection, 'source' => 'Doc', 'chunk_text' => 'Text', 'chunk_index' => 0, 'embedding' => [1.0, 0.0, 0.1]]);
    $other = User::factory()->create();
    $shared = $chunk(null);
    $elsewhere = $chunk(null, 'manuals');
    $mine = $chunk($this->workspace->owner_id);
    $theirs = $chunk($other->id);

    $this->deleteJson("{$this->base}/collections/policies?private=1")->assertOk()->assertJsonPath('data.deleted_count', 1);
    $this->assertModelMissing($mine);
    $this->assertModelExists($shared);
    $this->deleteJson("{$this->base}/collections/policies")->assertOk()->assertJsonPath('data.deleted_count', 1);
    $this->assertModelMissing($shared);
    $this->assertModelExists($theirs);
    $this->deleteJson("{$this->base}/collections/policies")->assertNotFound();

    $this->deleteJson("{$this->base}/{$theirs->id}")->assertNotFound();
    $this->deleteJson("{$this->base}/{$elsewhere->id}")->assertNoContent();
    $this->assertModelMissing($elsewhere);
    $this->assertModelExists($theirs);
});
