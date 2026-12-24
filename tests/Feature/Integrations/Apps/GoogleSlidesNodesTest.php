<?php

declare(strict_types=1);

use App\Data\Integrations\NodeContext;
use App\Models\Integrations\Connector;
use App\Models\Integrations\ConnectorCredential;
use App\Models\Workspaces\Workspace;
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
    ConnectorCredential::query()->create([
        'workspace_id' => $this->workspace->id,
        'connector_id' => Connector::query()->where('key', 'google_slides')->sole()->id,
        'name' => 'Main',
        'data' => ['access_token' => 'ya29-test'],
    ]);
});

/**
 * Run a Google Slides node with the workspace's connected account.
 *
 * @param  array<string, mixed>  $config
 *
 * @return array<string, mixed>
 */
function runGoogleSlidesNode(string $type, array $config = []): array
{
    return resolve(NodeRegistry::class)->resolve($type)->execute(new NodeContext(test()->workspace->id), $config);
}

it('registers every google slides node under the google_slides category', function (): void {
    foreach (['create_presentation', 'get_presentation', 'replace_text', 'add_slide'] as $suffix) {
        expect(AsNode::of(resolve(NodeRegistry::class)->resolve("google_slides_{$suffix}")::class)?->category)->toBe('google_slides');
    }
});

it('creates a presentation and returns its link', function (): void {
    Http::fake(['slides.googleapis.com/*' => Http::response(['presentationId' => 'p1', 'title' => 'Review'])]);

    $output = runGoogleSlidesNode('google_slides_create_presentation', ['title' => 'Review']);

    expect($output)->toBe(['presentation_id' => 'p1', 'title' => 'Review', 'url' => 'https://docs.google.com/presentation/d/p1/edit']);
    Http::assertSent(fn (Request $request): bool => $request->hasHeader('Authorization', 'Bearer ya29-test'));
});

it('reads the text on every slide, including tables', function (): void {
    Http::fake(['slides.googleapis.com/*' => Http::response([
        'presentationId' => 'p1',
        'title' => 'Review',
        'slides' => [
            ['objectId' => 's1', 'pageElements' => [
                ['shape' => ['text' => ['textElements' => [['textRun' => ['content' => "Q1 results\n"]]]]]],
                ['shape' => ['text' => ['textElements' => [['textRun' => ['content' => "Up 10%\n"]]]]]],
                ['image' => []],
            ]],
            ['objectId' => 's2', 'pageElements' => [
                ['table' => ['tableRows' => [['tableCells' => [
                    ['text' => ['textElements' => [['textRun' => ['content' => 'Region']]]]],
                    ['text' => ['textElements' => [['textRun' => ['content' => 'EU']]]]],
                ]]]]],
            ]],
        ],
    ])]);

    $output = runGoogleSlidesNode('google_slides_get_presentation', ['presentation_id' => 'p1']);

    expect($output)->toBe([
        'presentation_id' => 'p1',
        'title' => 'Review',
        'slide_count' => 2,
        'slides' => [
            ['number' => 1, 'slide_id' => 's1', 'text' => "Q1 results\nUp 10%"],
            ['number' => 2, 'slide_id' => 's2', 'text' => 'RegionEU'],
        ],
    ]);
});

it('replaces placeholders across the presentation', function (): void {
    Http::fake(['slides.googleapis.com/*' => Http::response(['presentationId' => 'p1', 'replies' => [['replaceAllText' => ['occurrencesChanged' => 3]]]])]);

    $output = runGoogleSlidesNode('google_slides_replace_text', ['presentation_id' => 'p1', 'replacements' => ['{{client}}' => 'Acme']]);

    expect($output)->toBe(['presentation_id' => 'p1', 'occurrences_changed' => 3]);
    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/presentations/p1:batchUpdate')
        && $request['requests'][0]['replaceAllText']['containsText'] === ['text' => '{{client}}', 'matchCase' => true]);
});

it('refuses a replace with nothing to replace', function (): void {
    Http::fake();

    runGoogleSlidesNode('google_slides_replace_text', ['presentation_id' => 'p1', 'replacements' => ['' => 'x']]);
})->throws(InvalidArgumentException::class, 'at least one text');

it('adds a slide and fills its title and body placeholders', function (): void {
    Http::fake(['slides.googleapis.com/*' => Http::response(['replies' => []])]);

    $output = runGoogleSlidesNode('google_slides_add_slide', ['presentation_id' => 'p1', 'layout' => 'TITLE_AND_BODY', 'title' => 'Agenda', 'body' => "One\nTwo"]);

    expect($output['slide_id'])->toStartWith('slide_');
    Http::assertSent(function (Request $request): bool {
        $requests = $request['requests'];
        $mappings = $requests[0]['createSlide']['placeholderIdMappings'];

        return $requests[0]['createSlide']['slideLayoutReference'] === ['predefinedLayout' => 'TITLE_AND_BODY']
            && $mappings[0]['layoutPlaceholder'] === ['type' => 'TITLE', 'index' => 0]
            && $mappings[1]['layoutPlaceholder'] === ['type' => 'BODY', 'index' => 0]
            && $requests[1]['insertText'] === ['objectId' => $mappings[0]['objectId'], 'text' => 'Agenda']
            && $requests[2]['insertText'] === ['objectId' => $mappings[1]['objectId'], 'text' => "One\nTwo"];
    });
});

it('adds a blank slide with no placeholders or text', function (): void {
    Http::fake(['slides.googleapis.com/*' => Http::response(['replies' => []])]);

    runGoogleSlidesNode('google_slides_add_slide', ['presentation_id' => 'p1', 'layout' => 'BLANK', 'title' => 'ignored']);

    Http::assertSent(fn (Request $request): bool => count($request['requests']) === 1 && ! isset($request['requests'][0]['createSlide']['placeholderIdMappings']));
});

it('only inserts text that was given', function (): void {
    Http::fake(['slides.googleapis.com/*' => Http::response(['replies' => []])]);

    runGoogleSlidesNode('google_slides_add_slide', ['presentation_id' => 'p1', 'layout' => 'TITLE_ONLY', 'title' => 'Hello']);

    Http::assertSent(fn (Request $request): bool => count($request['requests']) === 2 && $request['requests'][1]['insertText']['text'] === 'Hello');
});

it('falls back to the title and body layout for an unknown layout', function (): void {
    Http::fake(['slides.googleapis.com/*' => Http::response(['replies' => []])]);

    runGoogleSlidesNode('google_slides_add_slide', ['presentation_id' => 'p1', 'layout' => 'NOPE']);

    Http::assertSent(fn (Request $request): bool => $request['requests'][0]['createSlide']['slideLayoutReference']['predefinedLayout'] === 'TITLE_AND_BODY');
});
