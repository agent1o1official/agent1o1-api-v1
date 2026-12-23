<?php

declare(strict_types=1);

use App\Actions\Artifacts\DeleteArtifact;
use App\Actions\Artifacts\StoreArtifact;
use App\Data\Knowledge\FileReader;
use App\Enums\Artifacts\ArtifactKind;
use App\Enums\Artifacts\ArtifactOrigin;
use App\Enums\Channels\ChannelKind;
use App\Enums\Channels\ChannelMessageStatus;
use App\Enums\Channels\MessageDirection;
use App\Enums\Runtime\TurnStatus;
use App\Enums\Workspaces\Role;
use App\Models\Artifacts\Artifact;
use App\Models\Artifacts\ArtifactShare;
use App\Models\Auth\User;
use App\Models\Channels\ChannelAccount;
use App\Models\Channels\ChannelConversation;
use App\Models\Channels\ChannelMessage;
use App\Models\Knowledge\DocumentEmbedding;
use App\Models\Runtime\Session;
use App\Models\Runtime\Turn;
use App\Models\Workspaces\Workspace;
use App\Services\Artifacts\CsvGuard;
use App\Services\Artifacts\DocumentRenderer;
use App\Services\Knowledge\KnowledgeBase;
use App\Services\Runtime\TurnFiles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Ai\Embeddings;
use Laravel\Ai\Files\Document;
use Laravel\Ai\Files\Image;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Storage::fake('local');
    $this->workspace = Workspace::factory()->create();
    $this->base = "/api/v1/workspaces/{$this->workspace->id}/artifacts";
    $this->member = User::factory()->create();
    $this->workspace->members()->create(['user_id' => $this->member->id, 'role' => Role::Editor, 'joined_at' => now()]);
    $this->viewer = User::factory()->create();
    $this->workspace->members()->create(['user_id' => $this->viewer->id, 'role' => Role::Viewer, 'joined_at' => now()]);
    Passport::actingAs($this->member);
});

it('uploads work, adds versions to it, lists only the newest, and downloads any version', function (): void {
    $first = $this->post($this->base, ['file' => UploadedFile::fake()->createWithContent('plan.md', '# v1'), 'title' => 'Launch plan'])->assertCreated()
        ->assertJsonPath('data.artifact.kind', 'document')->assertJsonPath('data.artifact.origin', 'uploaded')->assertJsonPath('data.artifact.version', 1)->json('data.artifact');
    $second = $this->post($this->base, ['file' => UploadedFile::fake()->createWithContent('plan.md', '# v2'), 'group_id' => $first['group_id']])->assertCreated()
        ->assertJsonPath('data.artifact.version', 2)->assertJsonPath('data.artifact.title', 'Launch plan')->json('data.artifact');
    $this->post($this->base, ['file' => UploadedFile::fake()->create('sheet.csv', 1, 'text/csv')])->assertCreated()->assertJsonPath('data.artifact.kind', 'sheet');

    $this->getJson($this->base)->assertOk()->assertJsonCount(2, 'data');
    $this->getJson("{$this->base}?kind=document")->assertJsonCount(1, 'data')->assertJsonPath('data.0.version', 2);
    $this->getJson("{$this->base}/{$second['id']}")->assertOk()->assertJsonCount(2, 'data.artifact.versions');

    expect($this->get("{$this->base}/{$first['id']}/download")->assertOk()->streamedContent())->toBe('# v1')
        ->and($this->get("{$this->base}/{$second['id']}/download")->streamedContent())->toBe('# v2');
});

it('names each version and links to the ones a browser can show', function (): void {
    $first = $this->post($this->base, ['file' => UploadedFile::fake()->createWithContent('draft.md', '# v1')])->assertCreated()->json('data.artifact');
    Passport::actingAs($this->workspace->owner);
    $second = $this->post($this->base, ['file' => UploadedFile::fake()->create('final.zip', 1, 'application/zip'), 'group_id' => $first['group_id']])->assertCreated()->json('data.artifact');

    $versions = $this->getJson("{$this->base}/{$second['id']}")->assertOk()
        ->assertJsonPath('data.artifact.versions.0.filename', 'final.zip')
        ->assertJsonPath('data.artifact.versions.0.preview_url', null)
        ->assertJsonPath('data.artifact.versions.0.created_by', $this->workspace->owner_id)
        ->assertJsonPath('data.artifact.versions.1.filename', 'draft.md')
        ->assertJsonPath('data.artifact.versions.1.origin', 'uploaded')
        ->assertJsonPath('data.artifact.versions.1.created_by', $this->member->id)
        ->json('data.artifact.versions');

    expect($this->get($versions[1]['preview_url'])->assertOk()->streamedContent())->toBe('# v1');
});

it('finds work by its title or its filename', function (): void {
    $this->post($this->base, ['file' => UploadedFile::fake()->createWithContent('q3-final.md', '# Q3'), 'title' => 'Launch plan'])->assertCreated();
    $this->post($this->base, ['file' => UploadedFile::fake()->createWithContent('notes.md', '# Notes')])->assertCreated();

    $this->getJson("{$this->base}?search=launch")->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.title', 'Launch plan');
    $this->getJson("{$this->base}?search=q3-final.md")->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.title', 'Launch plan');
    $this->getJson("{$this->base}?search=launch&kind=image")->assertOk()->assertJsonCount(0, 'data');
});

it('keeps work private to its creator until it is opened to the workspace or shared', function (): void {
    $id = $this->post($this->base, ['file' => UploadedFile::fake()->createWithContent('notes.txt', 'secret')])->json('data.artifact.id');

    Passport::actingAs($this->viewer);
    $this->getJson($this->base)->assertJsonCount(0, 'data');
    $this->getJson("{$this->base}/{$id}")->assertNotFound();
    $this->post($this->base, ['file' => UploadedFile::fake()->create('x.txt', 1)])->assertForbidden();

    Passport::actingAs($this->member);
    $this->postJson("{$this->base}/{$id}/shares", ['user_id' => User::factory()->create()->id])->assertUnprocessable();
    $this->postJson("{$this->base}/{$id}/shares", ['user_id' => $this->viewer->id])->assertOk()->assertJsonPath('data.artifact.shares.0.user_id', $this->viewer->id);

    Passport::actingAs($this->viewer);
    $this->getJson("{$this->base}/{$id}")->assertOk();
    $this->patchJson("{$this->base}/{$id}", ['title' => 'Mine now'])->assertForbidden();

    Passport::actingAs($this->member);
    $this->deleteJson("{$this->base}/{$id}/shares/{$this->viewer->id}")->assertOk();
    $this->patchJson("{$this->base}/{$id}", ['access' => 'workspace', 'title' => 'Team notes'])->assertOk()->assertJsonPath('data.artifact.title', 'Team notes');

    Passport::actingAs($this->viewer);
    $this->getJson($this->base)->assertJsonCount(1, 'data')->assertJsonPath('data.0.title', 'Team notes');

    Passport::actingAs($this->workspace->owner);
    $this->deleteJson("{$this->base}/{$id}")->assertNoContent();
    expect(Artifact::query()->count())->toBe(0)->and(Artifact::withTrashed()->count())->toBe(1);
});

it('previews safe kinds from a short-lived signed link, sandboxed', function (): void {
    $artifact = $this->post($this->base, ['file' => UploadedFile::fake()->createWithContent('page.html', '<script>alert(1)</script>')])->json('data.artifact');

    $this->get($artifact['preview_url'])->assertOk()->assertHeader('Content-Security-Policy', 'sandbox')->assertHeader('X-Content-Type-Options', 'nosniff');
    $this->get(route('internal.artifacts.preview', ['artifact' => $artifact['id']]))->assertForbidden();

    $zip = $this->post($this->base, ['file' => UploadedFile::fake()->create('bundle.zip', 1, 'application/zip')])->json('data.artifact');
    expect($zip['preview_url'])->toBeNull()->and($zip['kind'])->toBe('file');
});

it('stores made work for what it belongs to, with its sources, as a file a model can read', function (): void {
    $store = resolve(StoreArtifact::class);
    $made = $store->handle($this->workspace, 'chart.png', 'image/png', 'png-bytes', ArtifactOrigin::Made, subject: $this->workspace, sources: [['title' => 'Q3 report', 'url' => 'https://example.com/q3']]);
    $next = $store->handle($this->workspace, 'chart.png', 'image/png', 'png-bytes-2', ArtifactOrigin::Made, groupId: $made->group_id);
    $text = $store->handle($this->workspace, 'summary.md', 'text/markdown', '# Summary', ArtifactOrigin::Made, kind: ArtifactKind::Document);

    expect($made->kind)->toBe(ArtifactKind::Image)
        ->and($next->version)->toBe(2)
        ->and($next->subject_id)->toBe($this->workspace->id)
        ->and($made->sources)->toBe([['title' => 'Q3 report', 'url' => 'https://example.com/q3']])
        ->and($made->toPromptAttachment())->toBeInstanceOf(Image::class)
        ->and($text->toPromptAttachment())->toBeInstanceOf(Document::class);

    Passport::actingAs($this->viewer);
    $this->getJson("{$this->base}?subject_type=workspace&subject_id={$this->workspace->id}")->assertJsonCount(0, 'data');
    Passport::actingAs($this->member);
    $this->getJson("{$this->base}?subject_type=workspace&subject_id={$this->workspace->id}")->assertJsonCount(1, 'data')->assertJsonPath('data.0.version', 2);
});

it('keeps the previous version as the latest when moving the next one into place throws', function (): void {
    $store = resolve(StoreArtifact::class);
    $first = $store->handle($this->workspace, 'plan.md', 'text/markdown', 'one', ArtifactOrigin::Made);
    $disk = config()->string('artifacts.disk');
    $failing = Mockery::mock(Storage::disk($disk))->makePartial();
    $failing->shouldReceive('move')->andThrow(new RuntimeException('The bucket is unreachable.'));
    Storage::set($disk, $failing);

    expect(fn () => $store->handle($this->workspace, 'plan.md', 'text/markdown', 'two', ArtifactOrigin::Made, groupId: $first->group_id))->toThrow(RuntimeException::class, 'The bucket is unreachable.');

    expect(Artifact::withTrashed()->where('group_id', $first->group_id)->orderByDesc('version')->first()?->id)->toBe($first->id)
        ->and(Storage::disk($disk)->allFiles("artifacts/{$this->workspace->id}/.incoming"))->toBe([]);
});

it('hands a file only to the turn that made it, even when a later turn was already waiting', function (): void {
    $session = Session::query()->create(['workspace_id' => $this->workspace->id, 'user_id' => $this->member->id, 'host' => 'fake_host']);
    $turn = fn (): Turn => $session->turns()->create(['user_message_id' => $session->messages()->create(['role' => 'user', 'content' => 'x'])->id, 'status' => TurnStatus::Running]);
    [$first, $queued] = [$turn(), $turn()];

    resolve(StoreArtifact::class)->handle($this->workspace, 'report.md', 'text/markdown', '# Report', ArtifactOrigin::Made, metadata: ['session_id' => $session->id, 'turn_id' => $first->id]);

    $files = resolve(TurnFiles::class);

    expect($files->of($first))->toHaveCount(1)
        ->and($files->of($queued))->toBe([]);
});

it('ends sharing and removes the text from agent search when work is deleted', function (): void {
    $artifact = resolve(StoreArtifact::class)->handle($this->workspace, 'plan.md', 'text/markdown', 'secret plan', ArtifactOrigin::Made, $this->member);
    $this->patchJson("{$this->base}/{$artifact->id}", ['access' => 'workspace'])->assertOk();
    $this->postJson("{$this->base}/{$artifact->id}/shares", ['user_id' => $this->viewer->id])->assertOk();
    DocumentEmbedding::query()->create(['workspace_id' => $this->workspace->id, 'collection' => DocumentEmbedding::ARTIFACT_COLLECTION_PREFIX.'agent', 'source' => 'plan.md', 'chunk_index' => 0, 'chunk_text' => 'secret plan', 'embedding' => [0.1], 'metadata' => ['group_id' => $artifact->group_id]]);

    $this->deleteJson("{$this->base}/{$artifact->id}")->assertNoContent();

    expect(ArtifactShare::query()->count())->toBe(0)
        ->and(DocumentEmbedding::query()->count())->toBe(0)
        ->and(Artifact::withTrashed()->findOrFail($artifact->id)->access->value)->toBe('restricted');
});

it('keeps work open to whoever made it after a manager uploads the next version', function (): void {
    $first = resolve(StoreArtifact::class)->handle($this->workspace, 'plan.md', 'text/markdown', 'one', ArtifactOrigin::Made, $this->viewer);
    $this->post($this->base, ['file' => UploadedFile::fake()->createWithContent('plan.md', 'two'), 'group_id' => $first->group_id])->assertCreated();

    Passport::actingAs($this->viewer);
    $this->getJson($this->base)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.version', 2);
});

it('refuses to filter by what work belongs to without a valid id', function (): void {
    $this->getJson("{$this->base}?subject_type=workspace")->assertUnprocessable();
    $this->getJson("{$this->base}?subject_type=workspace&subject_id=nope")->assertUnprocessable();
});

it('leaves linked images out of a Word document instead of fetching them', function (): void {
    $bytes = resolve(DocumentRenderer::class)->docx('Before ![a chart](http://127.0.0.1:1/internal.png) after');

    expect($bytes)->toStartWith('PK');
});

it('escapes text so a Word document with an ampersand or a less-than sign still opens', function (): void {
    $path = tempnam(sys_get_temp_dir(), 'docx');
    file_put_contents($path, resolve(DocumentRenderer::class)->docx('Research & Development: 3 < 5'));
    $zip = new ZipArchive;
    $zip->open($path);
    $xml = (string) $zip->getFromName('word/document.xml');
    $zip->close();
    File::delete($path);

    expect(simplexml_load_string($xml))->not->toBeFalse()->and($xml)->toContain('&amp;')->toContain('&lt;');
});

it('removes deleted work for good only after the retention period, and never while it is off', function (): void {
    $store = resolve(StoreArtifact::class);
    $artifact = $store->handle($this->workspace, 'plan.md', 'text/markdown', 'one', ArtifactOrigin::Made);
    resolve(DeleteArtifact::class)->handle($artifact);
    $this->travel(40)->days();

    $this->artisan('artifacts:prune')->assertSuccessful();
    expect(Artifact::withTrashed()->count())->toBe(1);

    config()->set('artifacts.retention_days', 60);
    $this->artisan('artifacts:prune')->assertSuccessful();
    expect(Artifact::withTrashed()->count())->toBe(1);

    config()->set('artifacts.retention_days', 30);
    $this->artisan('artifacts:prune')->assertSuccessful();
    expect(Artifact::withTrashed()->count())->toBe(0);
    Storage::disk($artifact->disk)->assertMissing($artifact->path);
});

it('clears the indexed text of deleted work once, keeping live work', function (): void {
    $store = resolve(StoreArtifact::class);
    $chunk = fn (Artifact $file): DocumentEmbedding => DocumentEmbedding::query()->create(['workspace_id' => $this->workspace->id, 'collection' => DocumentEmbedding::ARTIFACT_COLLECTION_PREFIX.'agent', 'source' => $file->filename, 'chunk_text' => 'x', 'embedding' => [0.1], 'metadata' => ['group_id' => $file->group_id]]);
    $gone = $store->handle($this->workspace, 'a.md', 'text/markdown', 'a', ArtifactOrigin::Made);
    $live = $store->handle($this->workspace, 'b.md', 'text/markdown', 'b', ArtifactOrigin::Made);
    $chunk($gone);
    $chunk($live);
    $gone->delete();

    $this->artisan('artifacts:clean-index')->assertSuccessful();
    $this->artisan('artifacts:clean-index')->assertSuccessful();

    expect(DocumentEmbedding::query()->pluck('source')->all())->toBe(['b.md']);
});

it('searches agent files only for someone who can open them', function (): void {
    config()->set('ai.providers.openai.key', 'platform-key');
    Embeddings::fake();
    $artifact = resolve(StoreArtifact::class)->handle($this->workspace, 'plan.md', 'text/markdown', 'launch', ArtifactOrigin::Made, $this->member, metadata: ['session_id' => 'mine']);
    $collection = DocumentEmbedding::ARTIFACT_COLLECTION_PREFIX.'agent';
    resolve(KnowledgeBase::class)->ingest($this->workspace, 'launch', 'plan.md', $collection, ['group_id' => $artifact->group_id]);
    $search = fn (?FileReader $reader): int => resolve(KnowledgeBase::class)->search($this->workspace, 'launch', [$collection], reader: $reader)->count();

    expect($search(null))->toBe(0)
        ->and($search(new FileReader('other', $this->viewer)))->toBe(0)
        ->and($search(new FileReader('other')))->toBe(0)
        ->and($search(new FileReader('mine')))->toBe(1)
        ->and($search(new FileReader('other', $this->member)))->toBe(1);
});

it('shortens names too long to store, and keeps model-made cells from running as formulas', function (): void {
    $artifact = resolve(StoreArtifact::class)->handle($this->workspace, str_repeat('a', 300).'.csv', 'text/csv', "name,total\n=cmd(),-5\n\"@x, y\",+1\n", ArtifactOrigin::Made, title: str_repeat('t', 300));

    expect(mb_strlen($artifact->filename))->toBe(255)
        ->and($artifact->filename)->toEndWith('.csv')
        ->and(mb_strlen($artifact->title))->toBe(255)
        ->and(Storage::disk($artifact->disk)->get($artifact->path))->toBe("name,total\n'=cmd(),-5\n\"'@x, y\",+1\n")
        ->and(CsvGuard::protect("a\t=1", "\t"))->toBe("a\t'=1");
});

it('prunes only the customer files of a disconnected channel that nothing keeps, and changes nothing on a dry run', function (): void {
    config()->set('artifacts.retention_days', 30);
    $store = resolve(StoreArtifact::class);
    $gone = (string) Str::uuid7();
    $file = fn (string $name, ?User $sender = null): Artifact => tap(
        $store->handle($this->workspace, $name, 'text/plain', $name, ArtifactOrigin::Uploaded, $sender, metadata: ['channel' => 'whatsapp']),
        fn (Artifact $artifact) => $artifact->forceFill(['subject_type' => new ChannelConversation()->getMorphClass(), 'subject_id' => $gone])->save(),
    );
    $orphan = $file('orphan.txt');
    $named = $file('named.txt');
    $shared = $file('shared.txt');
    $opened = $file('opened.txt');
    $members = $file('mine.txt', $this->member);
    ArtifactShare::query()->create(['group_id' => $shared->group_id, 'user_id' => $this->viewer->id]);
    $opened->update(['access' => 'workspace']);
    $session = Session::query()->create(['workspace_id' => $this->workspace->id, 'host' => 'fake_host']);
    $session->messages()->create(['role' => 'user', 'content' => 'x', 'attachments' => [$named->id]]);
    $this->travel(2)->days();

    $this->artisan('artifacts:prune', ['--dry-run' => true])->assertSuccessful();
    expect(Artifact::query()->count())->toBe(5);

    $this->artisan('artifacts:prune')->assertSuccessful();
    expect(Artifact::query()->pluck('id')->sort()->values()->all())->toBe(collect([$named->id, $shared->id, $opened->id, $members->id])->sort()->values()->all());
    Storage::disk($orphan->disk)->assertExists($orphan->path);

    $this->travel(31)->days();
    $this->artisan('artifacts:prune')->assertSuccessful();
    Storage::disk($orphan->disk)->assertMissing($orphan->path);
});

it('keeps a channel inbox file while its message still waits to be read', function (): void {
    config()->set('artifacts.retention_days', 30);
    $account = ChannelAccount::query()->create(['workspace_id' => $this->workspace->id, 'kind' => ChannelKind::Telegram, 'name' => 'Bot', 'webhook_secret' => 'secret']);
    Storage::disk('local')->put('channel-inbox/waiting', 'bytes');
    $message = ChannelMessage::query()->create(['account_id' => $account->id, 'direction' => MessageDirection::Inbound, 'idempotency_key' => 'in:1', 'status' => ChannelMessageStatus::Received]);
    $this->travel(31)->days();

    $this->artisan('artifacts:prune')->assertSuccessful();
    Storage::disk('local')->assertExists('channel-inbox/waiting');

    $message->forceFill(['status' => ChannelMessageStatus::Ignored])->save();
    $this->artisan('artifacts:prune', ['--dry-run' => true])->assertSuccessful();
    Storage::disk('local')->assertExists('channel-inbox/waiting');
    $this->artisan('artifacts:prune')->assertSuccessful();
    Storage::disk('local')->assertMissing('channel-inbox/waiting');
});
