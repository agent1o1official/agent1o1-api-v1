<?php

declare(strict_types=1);

use App\Data\Integrations\NodeContext;
use App\Models\Ai\ModelCatalog;
use App\Models\Knowledge\DocumentEmbedding;
use App\Models\Workspaces\Workspace;
use App\Services\Http\SafeHttp;
use App\Services\Integrations\Registry\NodeRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Laravel\Ai\Audio;
use Laravel\Ai\Embeddings;
use Laravel\Ai\Image;
use Laravel\Ai\Transcription;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Http::preventStrayRequests();
    config()->set('ai.providers.anthropic', ['driver' => 'anthropic', 'key' => 'platform-anthropic']);
    config()->set('ai.providers.openai', ['driver' => 'openai', 'key' => 'platform-openai']);
    config()->set('ai.providers.gemini', ['driver' => 'gemini', 'key' => 'platform-gemini']);
    config()->set('ai.pricing.price_enforcement', 'off');
    $this->workspace = Workspace::factory()->create();
    $this->context = new NodeContext($this->workspace->id, $this->workspace->owner_id, runId: (string) str()->uuid());
    $model = ModelCatalog::query()->create(['slug' => 'claude', 'display_name' => 'Claude', 'brand' => 'anthropic', 'is_active' => true]);
    $model->routes()->create(['execution_provider' => 'anthropic', 'execution_model_id' => 'claude-x', 'priority' => 0, 'is_enabled' => true]);
});

/** Make Anthropic answer each text in turn. */
function claudeAnswers(string ...$texts): void
{
    $sequence = Http::fakeSequence('api.anthropic.com/*');

    foreach ($texts as $text) {
        $sequence->push([
            'id' => 'msg_1', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-x', 'content' => [['type' => 'text', 'text' => $text]],
            'stop_reason' => 'end_turn', 'usage' => ['input_tokens' => 10, 'output_tokens' => 5],
        ]);
    }
}

/** Determine whether the prompt sent to Anthropic held every text. */
function claudeSaw(string ...$texts): void
{
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'api.anthropic.com') && array_all($texts, fn (string $text): bool => str_contains((string) json_encode($request->data(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $text)));
}

/**
 * Run an AI step on the catalogue model.
 *
 * @param  array<string, mixed>  $config
 *
 * @return array<string, mixed>
 */
function aiStep(object $test, string $type, array $config): array
{
    return resolve(NodeRegistry::class)->resolve($type)->execute($test->context, ['model_catalog_slug' => 'claude', ...$config]);
}

/**
 * Add a passage to a workspace's knowledge base.
 *
 * @param  list<float>  $embedding
 * @param  array<string, mixed>  $extra
 */
function knowledgeChunk(Workspace $workspace, string $source, string $text, array $embedding, array $extra = []): DocumentEmbedding
{
    return DocumentEmbedding::query()->create(['workspace_id' => $workspace->id, 'collection' => 'default', 'source' => $source, 'chunk_index' => 0, 'chunk_text' => $text, 'embedding' => $embedding, ...$extra]);
}

it('searches the shared knowledge base and wraps the passages as untrusted context', function (): void {
    Embeddings::fake([[[1.0, 0.0, 0.0]]]);
    knowledgeChunk($this->workspace, 'Refund policy', 'Refunds are issued within 14 days.', [0.9, 0.1, 0.0], ['collection' => 'policies']);
    knowledgeChunk($this->workspace, 'Shipping', 'We ship worldwide.', [0.0, 1.0, 0.0]);

    $output = aiStep($this, 'knowledge_search', ['query' => 'refunds', 'max_results' => 3]);

    expect($output)->toMatchArray(['count' => 1, 'found' => true, 'result' => 'found'])
        ->and($output['results'][0])->toMatchArray(['source' => 'Refund policy', 'collection' => 'policies'])
        ->and($output['context'])->toStartWith('<untrusted_content')
        ->and($output['context'])->toContain('Refunds are issued within 14 days.');
});

it('can limit a knowledge search to one collection', function (): void {
    Embeddings::fake([[[1.0, 0.0]]]);
    knowledgeChunk($this->workspace, 'a', 'alpha text', [1.0, 0.0], ['collection' => 'one']);
    knowledgeChunk($this->workspace, 'b', 'beta text', [1.0, 0.0], ['collection' => 'two']);

    expect(array_column(aiStep($this, 'knowledge_search', ['query' => 'text', 'collection' => 'two'])['results'], 'source'))->toBe(['b']);
});

it("never shows a workflow a member's private knowledge or another workspace's", function (): void {
    Embeddings::fake([[[1.0, 0.0]]]);
    knowledgeChunk($this->workspace, 'shared', 'shared note', [1.0, 0.0]);
    knowledgeChunk($this->workspace, 'private', 'private note', [1.0, 0.0], ['owner_id' => $this->workspace->owner_id]);
    knowledgeChunk(Workspace::factory()->create(), 'foreign', 'foreign note', [1.0, 0.0]);

    expect(array_column(aiStep($this, 'knowledge_search', ['query' => 'note'])['results'], 'source'))->toBe(['shared']);
});

it('reports none when nothing matches', function (): void {
    Embeddings::fake([[[1.0, 0.0]]]);

    expect(aiStep($this, 'knowledge_search', ['query' => 'anything']))->toMatchArray(['count' => 0, 'found' => false, 'result' => 'none', 'context' => '']);
});

it('saves text to the knowledge base, replacing an earlier version of the same name, and refuses one with no name', function (): void {
    Embeddings::fake();

    aiStep($this, 'knowledge_save', ['text' => 'First version.', 'source' => 'Policy', 'collection' => 'docs']);

    expect(aiStep($this, 'knowledge_save', ['text' => 'Second version.', 'source' => 'Policy', 'collection' => 'docs']))->toMatchArray(['source' => 'Policy', 'collection' => 'docs'])
        ->and(DocumentEmbedding::query()->where('workspace_id', $this->workspace->id)->where('source', 'Policy')->pluck('chunk_text')->all())->toBe(['Second version.'])
        ->and(fn (): array => aiStep($this, 'knowledge_save', ['text' => 'x', 'source' => ' ']))->toThrow(InvalidArgumentException::class, 'name')
        ->and(fn (): array => aiStep($this, 'knowledge_save', ['text' => '  ', 'source' => 'Policy']))->toThrow(InvalidArgumentException::class);
});

it('answers from provided text and names the source it used, or says the sources lack the answer', function (): void {
    claudeAnswers('{"answered": true, "answer": "Within 14 days.", "used": [1]}', '{"answered": false, "answer": "The policy does not mention exchanges.", "used": []}');

    $answered = aiStep($this, 'ai_answer', ['question' => 'How long do refunds take?', 'context' => 'Refunds are issued within 14 days.', 'use_knowledge_base' => false]);
    $missing = aiStep($this, 'ai_answer', ['question' => 'Can I exchange?', 'context' => 'Refunds within 14 days.', 'use_knowledge_base' => false]);

    expect($answered)->toMatchArray(['answer' => 'Within 14 days.', 'found' => true, 'result' => 'answered'])
        ->and($answered['sources'][0]['label'])->toBe('Provided text')
        ->and($missing)->toMatchArray(['found' => false, 'result' => 'not_found', 'answer' => 'The policy does not mention exchanges.', 'sources' => []]);
    claudeSaw('<untrusted_content', 'Refunds are issued');
});

it('does not ask the model at all when there is nothing to read', function (): void {
    Embeddings::fake([[[1.0, 0.0]]]);

    expect(aiStep($this, 'ai_answer', ['question' => 'Anything?']))->toMatchArray(['found' => false, 'result' => 'not_found']);
    Http::assertNothingSent();
});

it('answers from the knowledge base and ignores source numbers the model made up', function (): void {
    Embeddings::fake([[[1.0, 0.0]]]);
    knowledgeChunk($this->workspace, 'FAQ', 'Yes, we ship to Canada.', [1.0, 0.0]);
    claudeAnswers('{"answered": true, "answer": "Yes.", "used": [1, 9, "x"]}');

    expect(array_column(aiStep($this, 'ai_answer', ['question' => 'Ship to Canada?'])['sources'], 'label'))->toBe(['FAQ']);
});

it('reads a pdf and extracts the fields asked for', function (): void {
    claudeAnswers('{"vendor": "Initech", "total": 120.5, "po": ""}');

    expect(aiStep($this, 'ai_read_file', [
        'file_base64' => base64_encode("%PDF-1.4\n1 0 obj\n<<>>\nendobj\n%%EOF"),
        'mime_type' => 'application/pdf',
        'fields' => ['vendor' => 'the vendor', 'total' => 'the total as a number', 'po' => 'the PO number'],
    ]))->toMatchArray(['vendor' => 'Initech', 'total' => 120.5, 'po' => null, 'data' => ['vendor' => 'Initech', 'total' => 120.5, 'po' => null]]);
    claudeSaw('"type":"document"');
});

it('reads an invoice with the preset fields plus any the builder adds, and transcribes with the transcribe preset', function (): void {
    claudeAnswers('{"invoice_number": "INV-7", "total": 99.5, "line_items": [{"description": "Widget", "amount": 99.5}], "po": "PO-1"}', "# Heading\n\nAll the text.");
    $pdf = base64_encode("%PDF-1.4\n%%EOF");

    $invoice = aiStep($this, 'ai_read_file', ['file_base64' => $pdf, 'mime_type' => 'application/pdf', 'preset' => 'invoice', 'fields' => ['po' => 'the PO number']]);
    $transcript = aiStep($this, 'ai_read_file', ['file_base64' => $pdf, 'mime_type' => 'application/pdf', 'preset' => 'transcribe']);

    expect($invoice)->toMatchArray(['invoice_number' => 'INV-7', 'total' => 99.5, 'due_date' => null, 'po' => 'PO-1', 'line_items' => [['description' => 'Widget', 'amount' => 99.5]]])
        ->and($invoice['data'])->toHaveKeys(['invoice_number', 'vendor_name', 'currency', 'total', 'line_items', 'po'])
        ->and($transcript['text'])->toBe("# Heading\n\nAll the text.");
    claudeSaw('due_date', 'po: the PO number');
    claudeSaw('Transcribe all of the text');
});

it('reads a file handed on from an earlier step, and downloads one from a link through the outbound guard', function (): void {
    $png = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';
    $this->app->instance(SafeHttp::class, new SafeHttp(fn (string $host): array => ['203.0.113.7']));
    Http::fake(['files.example.com/*' => Http::response(base64_decode($png, true), 200, ['Content-Type' => 'image/png'])]);
    claudeAnswers('A receipt.', 'A receipt.');

    expect(aiStep($this, 'ai_read_file', ['file' => ['content_base64' => $png, 'mime_type' => 'image/png', 'filename' => 'r.png'], 'task' => 'What is this?'])['text'])->toBe('A receipt.')
        ->and(aiStep($this, 'ai_read_file', ['file_url' => 'https://files.example.com/receipt.png', 'task' => 'What is this?'])['text'])->toBe('A receipt.');
});

it('refuses a file type it cannot read, a request with nothing to do and a link to a private address', function (array $config): void {
    expect(fn (): array => aiStep($this, 'ai_read_file', $config))->toThrow(InvalidArgumentException::class);

    Http::assertNothingSent();
})->with([
    'zip' => [['file_base64' => base64_encode('PK'), 'mime_type' => 'application/zip', 'task' => 'x']],
    'no task' => [['file_base64' => base64_encode('x'), 'mime_type' => 'image/png']],
    'private link' => [['file_url' => 'http://127.0.0.1/secret.pdf', 'task' => 'x']],
]);

it('flags text at or above the chosen severity', function (string $severity, string $flagFrom, bool $flagged): void {
    claudeAnswers((string) json_encode(['severity' => $severity, 'categories' => ['spam'], 'reason' => 'Looks like spam.']));

    expect(aiStep($this, 'ai_moderate', ['text' => 'Buy now!!!', 'flag_from' => $flagFrom]))->toMatchArray(['flagged' => $flagged, 'result' => $flagged ? 'flagged' : 'clean', 'severity' => $severity, 'categories' => ['spam']]);
})->with([
    'medium flagged by default' => ['medium', 'medium', true],
    'low passes at medium' => ['low', 'medium', false],
    'low flagged from low' => ['low', 'low', true],
    'medium passes at high' => ['medium', 'high', false],
    'high flagged at high' => ['high', 'high', true],
    'none is clean' => ['none', 'low', false],
]);

it('treats a severity it does not recognise as medium rather than letting it through', function (): void {
    claudeAnswers('{"severity": "catastrophic", "categories": [], "reason": "?"}');

    expect(aiStep($this, 'ai_moderate', ['text' => 'x']))->toMatchArray(['severity' => 'medium', 'flagged' => true]);
});

it('compares two versions and reports the changes', function (): void {
    claudeAnswers((string) json_encode([
        'summary' => 'The fee went up.',
        'significance' => 'significant',
        'changes' => [['type' => 'changed', 'before' => '$10', 'after' => '$12', 'importance' => 'high'], ['type' => 'bogus', 'importance' => 'huge']],
    ]));

    $output = aiStep($this, 'ai_compare', ['original' => 'The fee is $10.', 'revised' => 'The fee is $12.']);

    expect($output)->toMatchArray(['significance' => 'significant', 'result' => 'significant'])
        ->and($output['changes'][0])->toMatchArray(['type' => 'changed', 'before' => '$10', 'after' => '$12', 'importance' => 'high'])
        ->and($output['changes'][1])->toMatchArray(['type' => 'changed', 'importance' => 'medium']);
});

it('answers identical text without asking the model', function (): void {
    expect(aiStep($this, 'ai_compare', ['original' => "Same  text\n", 'revised' => 'Same text']))->toMatchArray(['result' => 'identical', 'changes' => []]);

    Http::assertNothingSent();
});

it('transcribes a recording, and refuses something that is not audio', function (): void {
    Transcription::fake(['Hello team, here is the update.']);

    expect(aiStep($this, 'ai_transcribe', ['file_base64' => base64_encode('RIFF....WAVEfmt '), 'mime_type' => 'audio/wav', 'language' => 'en'])['text'])->toBe('Hello team, here is the update.')
        ->and(fn (): array => aiStep($this, 'ai_transcribe', ['file_base64' => base64_encode('%PDF-1.4'), 'mime_type' => 'application/pdf']))->toThrow(InvalidArgumentException::class);
});

it('turns text into an audio file other steps can attach, and refuses text too long to speak', function (): void {
    Audio::fake();

    $output = aiStep($this, 'ai_speech', ['text' => 'Your report is ready.', 'voice' => 'female', 'style' => 'calm']);

    expect($output['file'])->toHaveKeys(['filename', 'mime_type', 'size', 'content_base64'])
        ->and($output['file']['filename'])->toStartWith('speech.')
        ->and($output['size'])->toBe($output['file']['size'])
        ->and(fn (): array => aiStep($this, 'ai_speech', ['text' => str_repeat('a', 4001)]))->toThrow(InvalidArgumentException::class, 'too long');
    Audio::assertGenerated(fn (mixed $prompt): bool => str_contains((string) ($prompt->text ?? ''), 'Your report is ready.'));
});

it('creates an image and returns it as a file, refusing an empty or oversized description', function (): void {
    Image::fake();

    $output = aiStep($this, 'ai_image', ['prompt' => 'A lighthouse at dusk', 'shape' => 'landscape', 'quality' => 'high']);

    expect($output['file'])->toHaveKeys(['filename', 'mime_type', 'size', 'content_base64'])
        ->and($output['file']['filename'])->toStartWith('image.')
        ->and(fn (): array => aiStep($this, 'ai_image', ['prompt' => ' ']))->toThrow(InvalidArgumentException::class, 'is empty')
        ->and(fn (): array => aiStep($this, 'ai_image', ['prompt' => str_repeat('a', 4001)]))->toThrow(InvalidArgumentException::class, 'too long');
    Image::assertGenerated(fn (mixed $prompt): bool => str_contains($prompt->prompt, 'lighthouse'));
});
