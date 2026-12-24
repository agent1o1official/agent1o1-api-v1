<?php

declare(strict_types=1);

use App\Enums\Skills\SkillSourceStatus;
use App\Jobs\Skills\SyncSkillSourceJob;
use App\Models\Auth\User;
use App\Models\Integrations\Connector;
use App\Models\Integrations\ConnectorCredential;
use App\Models\Skills\Skill;
use App\Models\Skills\SkillSource;
use App\Models\Workspaces\Workspace;
use App\Services\Skills\Sources\GitHubSkillRepository;
use App\Services\Skills\Sources\SkillSync;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Http::preventStrayRequests();
    syncSetup('connectors');
    $this->workspace = Workspace::factory()->create();
    $this->base = "/api/v1/workspaces/{$this->workspace->id}/skill-sources";
    $this->github = ['head' => 'sha1', 'trees' => [], 'push' => true];
    Passport::actingAs($this->workspace->owner);
});

/** Pack files into a GitHub-style tarball, under a top folder. */
function skillTarball(array $files): string
{
    $path = sys_get_temp_dir().'/skills-test-'.Str::random(12).'.tar';
    $tar = new PharData($path);

    foreach ($files as $file => $content) {
        $tar->addFromString("acme-skills-abc/{$file}", $content);
    }

    $tar->compress(Phar::GZ);
    $body = (string) file_get_contents($path.'.gz');
    unset($tar);
    File::delete($path);
    File::delete($path.'.gz');

    return $body;
}

/** Gzip this many zero bytes, a megabyte at a time. */
function skillGzipBomb(int $bytes): string
{
    $deflate = deflate_init(ZLIB_ENCODING_GZIP);
    $body = '';

    for (; $bytes > 0; $bytes -= 1024 * 1024) {
        $body .= deflate_add($deflate, str_repeat("\0", min($bytes, 1024 * 1024)), ZLIB_NO_FLUSH);
    }

    return $body.deflate_add($deflate, '', ZLIB_FINISH);
}

/** Answer GitHub's API for one repository, with a tarball per commit, recording commits made. */
function fakeGitHub(object $test, array $tarballs): void
{
    Http::fake(function (Request $request) use ($test, $tarballs) {
        $path = (string) parse_url($request->url(), PHP_URL_PATH);

        return match (true) {
            $path === '/repos/acme/skills' => Http::response(['default_branch' => 'main', 'private' => false, 'permissions' => ['push' => $test->github['push']]]),
            $path === '/repos/acme/skills/branches/main' => Http::response(['commit' => ['sha' => $test->github['head']], 'protected' => false]),
            str_starts_with($path, '/repos/acme/skills/tarball/') => Http::response($tarballs[basename($path)] ?? '', isset($tarballs[basename($path)]) ? 200 : 404),
            str_starts_with($path, '/repos/acme/skills/git/commits/') && $request->method() === 'GET' => Http::response(['tree' => ['sha' => 'tree-base']]),
            $path === '/repos/acme/skills/git/trees' => (function () use ($test, $request) {
                $test->github['trees'][] = $request['tree'];

                return Http::response(['sha' => 'tree-new']);
            })(),
            $path === '/repos/acme/skills/git/commits' => Http::response(['sha' => 'sha-pushed']),
            str_starts_with($path, '/repos/acme/skills/git/refs/heads/') => Http::response(['object' => ['sha' => 'sha-pushed']]),
            default => Http::response(['message' => 'Not Found'], 404),
        };
    });
}

$skillMd = fn (string $name, string $body): string => "---\nname: {$name}\ndescription: >\n  Handles {$name}\n  requests.\n---\n{$body}\n";

it('previews a pasted repository link, and imports its skills one way', function () use ($skillMd): void {
    fakeGitHub($this, ['sha1' => skillTarball([
        'skills/triage/SKILL.md' => $skillMd('Triage', 'Sort tickets.'),
        'skills/triage/levels.md' => 'P1, P2',
        'skills/triage/score.py' => 'print(1)',
        'skills/triage/image.png' => "\x89PNG",
        'README.md' => 'Not a skill',
    ])]);

    $this->postJson("{$this->base}/preview", ['repo' => 'https://github.com/acme/skills/tree/main/skills'])
        ->assertOk()
        ->assertJsonPath('data.preview.branch', 'main')
        ->assertJsonPath('data.preview.path', 'skills')
        ->assertJsonPath('data.preview.skills.0', ['path' => 'skills/triage', 'name' => 'Triage', 'description' => 'Handles Triage requests.']);

    $id = $this->postJson($this->base, ['repo' => 'acme/skills', 'path' => 'skills'])->assertCreated()->json('data.source.id');
    $skill = Skill::query()->sole();

    expect(SkillSource::query()->findOrFail($id)->only(['last_commit_sha', 'skills_count']))->toBe(['last_commit_sha' => 'sha1', 'skills_count' => 1])
        ->and($skill->only(['name', 'description', 'instructions', 'source_path']))->toBe(['name' => 'Triage', 'description' => 'Handles Triage requests.', 'instructions' => 'Sort tickets.', 'source_path' => 'skills/triage'])
        ->and($skill->references()->pluck('title')->all())->toBe(['levels.md'])
        ->and($skill->scripts()->sole()->only(['name', 'language']))->toBe(['name' => 'score.py', 'language' => 'python']);

    $this->patchJson("/api/v1/workspaces/{$this->workspace->id}/skills/{$skill->id}", ['instructions' => 'Changed'])->assertUnprocessable();
    $this->postJson($this->base, ['repo' => 'acme/skills', 'path' => 'skills'])->assertJsonValidationErrors('repo');
});

it('removes skills the repository dropped, and leaves an unmoved branch alone', function () use ($skillMd): void {
    fakeGitHub($this, [
        'sha1' => skillTarball(['a/SKILL.md' => $skillMd('A', 'One.'), 'b/SKILL.md' => $skillMd('B', 'Two.')]),
        'sha2' => skillTarball(['a/SKILL.md' => $skillMd('A', 'One, revised.')]),
    ]);
    $id = $this->postJson($this->base, ['repo' => 'acme/skills'])->assertCreated()->json('data.source.id');
    $a = Skill::query()->where('name', 'A')->sole();

    resolve(SkillSync::class)->sync(SkillSource::query()->findOrFail($id));
    expect(Skill::query()->count())->toBe(2);

    $this->github['head'] = 'sha2';
    $this->postJson("{$this->base}/{$id}/sync")->assertOk();

    expect(Skill::query()->pluck('name')->all())->toBe(['A'])
        ->and($a->refresh()->only(['instructions', 'version']))->toBe(['instructions' => 'One, revised.', 'version' => 2]);
});

it('publishes edits made here to a two-way repository, and stops for a conflict until it is resolved', function () use ($skillMd): void {
    $account = ConnectorCredential::query()->create(['workspace_id' => $this->workspace->id, 'connector_id' => Connector::query()->where('key', 'github')->sole()->id, 'name' => 'Main', 'data' => ['access_token' => 'gho_1']]);
    fakeGitHub($this, [
        'sha1' => skillTarball(['triage/SKILL.md' => $skillMd('Triage', 'Sort tickets.')]),
        'sha2' => skillTarball(['triage/SKILL.md' => $skillMd('Triage', 'Sort tickets on GitHub.')]),
    ]);

    $id = $this->postJson($this->base, ['repo' => 'acme/skills', 'two_way' => true, 'credential_id' => $account->id])->assertCreated()->json('data.source.id');
    $skill = Skill::query()->sole();
    Http::assertSent(fn (Request $request): bool => $request->hasHeader('Authorization', 'Bearer gho_1'));

    $this->patchJson("/api/v1/workspaces/{$this->workspace->id}/skills/{$skill->id}", ['instructions' => 'Sort tickets by urgency.'])->assertOk();
    $this->getJson($this->base)->assertJsonPath('data.sources.0.pending_changes', ['triage']);
    $this->postJson("{$this->base}/{$id}/sync")->assertOk();

    expect($this->github['trees'][0][0])->toMatchArray(['path' => 'triage/SKILL.md'])
        ->and($this->github['trees'][0][0]['content'])->toContain('Sort tickets by urgency.')
        ->and(SkillSource::query()->findOrFail($id)->last_commit_sha)->toBe('sha-pushed');

    $this->patchJson("/api/v1/workspaces/{$this->workspace->id}/skills/{$skill->id}", ['instructions' => 'Sort tickets here again.'])->assertOk();
    $this->github['head'] = 'sha2';
    $this->postJson("{$this->base}/{$id}/sync")->assertOk();
    $source = SkillSource::query()->findOrFail($id);

    expect($source->status->value)->toBe('conflict');

    $this->postJson("{$this->base}/{$id}/resolve", ['path' => 'triage', 'resolution' => 'local', 'commit_sha' => 'sha2'])->assertOk();
    $this->postJson("{$this->base}/{$id}/sync")->assertOk();

    expect(SkillSource::query()->findOrFail($id)->status->value)->toBe('ready')
        ->and($this->github['trees'][1][0]['content'])->toContain('Sort tickets here again.');
});

it('adds a workspace skill to a connected two-way repository, in a folder of its own', function () use ($skillMd): void {
    $account = ConnectorCredential::query()->create(['workspace_id' => $this->workspace->id, 'connector_id' => Connector::query()->where('key', 'github')->sole()->id, 'name' => 'Main', 'data' => ['access_token' => 'gho_1']]);
    fakeGitHub($this, ['sha1' => skillTarball(['skills/triage/SKILL.md' => $skillMd('Triage', 'Sort tickets.')])]);
    $id = $this->postJson($this->base, ['repo' => 'acme/skills', 'path' => 'skills', 'two_way' => true, 'credential_id' => $account->id])->assertCreated()->json('data.source.id');
    $skill = $this->postJson("/api/v1/workspaces/{$this->workspace->id}/skills", ['name' => 'Refunds', 'instructions' => 'Pay them back.'])->assertCreated()->json('data.skill.id');

    $this->postJson("{$this->base}/{$id}/export", ['skill_id' => $skill, 'path' => 'triage'])->assertJsonValidationErrors('path');
    $this->postJson("{$this->base}/{$id}/export", ['skill_id' => $skill, 'path' => 'refunds'])->assertOk()->assertJsonPath('data.source.pending_changes', ['skills/refunds']);
    $this->postJson("{$this->base}/{$id}/sync")->assertOk()->assertJsonPath('data.source.status', 'ready')->assertJsonPath('data.source.pending_changes', []);

    expect($this->github['trees'][0][0])->toMatchArray(['path' => 'skills/refunds/SKILL.md'])
        ->and(Skill::query()->findOrFail($skill)->only(['skill_source_id', 'source_path']))->toBe(['skill_source_id' => $id, 'source_path' => 'skills/refunds']);
    $this->postJson("{$this->base}/{$id}/export", ['skill_id' => $skill, 'path' => 'again'])->assertJsonValidationErrors('skill_id');
});

it('refuses changes while the repository syncs, and keeps skills as ordinary ones on disconnect', function () use ($skillMd): void {
    fakeGitHub($this, ['sha1' => skillTarball(['triage/SKILL.md' => $skillMd('Triage', 'Sort tickets.')])]);
    $id = $this->postJson($this->base, ['repo' => 'acme/skills'])->assertCreated()->json('data.source.id');
    $skill = Skill::query()->sole();

    $lock = Cache::lock(SkillSync::lockName($id), 60);
    $lock->get();
    $this->patchJson("/api/v1/workspaces/{$this->workspace->id}/skills/{$skill->id}", ['color' => '#EF4444'])->assertStatus(409);
    $lock->release();

    $this->postJson("/api/v1/workspaces/{$this->workspace->id}/skills/{$skill->id}/copy")->assertCreated()->assertJsonPath('data.skill.name', 'Triage (copy)')->assertJsonPath('data.skill.origin_url', 'https://github.com/acme/skills/tree/HEAD/triage');

    $this->deleteJson("{$this->base}/{$id}?keep_skills=1")->assertNoContent();

    expect($skill->refresh()->only(['skill_source_id', 'source_path', 'origin_url']))->toBe(['skill_source_id' => null, 'source_path' => null, 'origin_url' => 'https://github.com/acme/skills/tree/HEAD/triage']);
});

it('advances a synced skill\'s version when only its references change, and leaves an unchanged sync alone', function () use ($skillMd): void {
    fakeGitHub($this, [
        'sha1' => skillTarball(['a/SKILL.md' => $skillMd('A', 'One.'), 'a/guide.md' => 'First guide', 'a/extra.md' => 'Extra']),
        'sha2' => skillTarball(['a/SKILL.md' => $skillMd('A', 'One.'), 'a/guide.md' => 'Revised guide', 'a/extra.md' => 'Extra']),
        'sha3' => skillTarball(['a/SKILL.md' => $skillMd('A', 'One.'), 'a/guide.md' => 'Revised guide']),
    ]);
    $id = $this->postJson($this->base, ['repo' => 'acme/skills'])->assertCreated()->json('data.source.id');
    $skill = Skill::query()->sole();
    expect($skill->version)->toBe(1);

    $this->github['head'] = 'sha2';
    $this->postJson("{$this->base}/{$id}/sync")->assertOk();
    expect($skill->refresh()->version)->toBe(2);

    $this->postJson("{$this->base}/{$id}/sync", ['force' => true])->assertOk();
    expect($skill->refresh()->version)->toBe(2);

    $this->github['head'] = 'sha3';
    $this->postJson("{$this->base}/{$id}/sync")->assertOk();
    expect($skill->refresh()->version)->toBe(3);
});

it('refuses a repository name made of dot segments', function (): void {
    $this->postJson("{$this->base}/preview", ['repo' => '../user'])->assertJsonValidationErrors('repo');
});

it('keeps conflicting file contents to those who manage skills', function (): void {
    SkillSource::query()->create(['workspace_id' => $this->workspace->id, 'repo' => 'acme/skills'])->forceFill(['sync_conflicts' => [['path' => 'triage', 'local' => ['run.py' => 'print(1)']]]])->save();
    $viewer = User::factory()->create();
    $this->workspace->members()->create(['user_id' => $viewer->id, 'role' => 'member']);

    $this->getJson($this->base)->assertJsonCount(1, 'data.sources.0.conflicts');

    Passport::actingAs($viewer);

    $this->getJson($this->base)->assertOk()->assertJsonCount(0, 'data.sources.0.conflicts');
});

it('connects without an account unless one is chosen', function () use ($skillMd): void {
    ConnectorCredential::query()->create(['workspace_id' => $this->workspace->id, 'connector_id' => Connector::query()->where('key', 'github')->sole()->id, 'name' => 'Main', 'data' => ['access_token' => 'gho_1']]);
    fakeGitHub($this, ['sha1' => skillTarball(['a/SKILL.md' => $skillMd('A', 'One.')])]);

    $this->postJson($this->base, ['repo' => 'acme/skills'])->assertCreated()->assertJsonPath('data.source.credential_id', null);

    Http::assertNotSent(fn (Request $request): bool => $request->hasHeader('Authorization'));
});

it('refuses a repository too large to download or unpack', function (string $body, string $message): void {
    fakeGitHub($this, ['sha1' => $body]);

    $this->postJson("{$this->base}/preview", ['repo' => 'acme/skills'])
        ->assertUnprocessable()
        ->assertJsonPath('message', $message);
})->with([
    'compressed' => [fn (): string => str_repeat('a', GitHubSkillRepository::MAX_ARCHIVE_BYTES + 1), 'The repository is larger than 25 MB. Keep skills in a smaller repository.'],
    'unpacked' => [fn (): string => skillGzipBomb(GitHubSkillRepository::MAX_UNPACKED_BYTES + 1), 'The unpacked repository is larger than 50 MB. Keep skills in a smaller repository.'],
]);

it('numbers a synced skill whose name is taken, without renaming it in the repository', function () use ($skillMd): void {
    $account = ConnectorCredential::query()->create(['workspace_id' => $this->workspace->id, 'connector_id' => Connector::query()->where('key', 'github')->sole()->id, 'name' => 'Main', 'data' => ['access_token' => 'gho_1']]);
    Skill::query()->create(['workspace_id' => $this->workspace->id, 'name' => 'Triage', 'slug' => 'triage', 'instructions' => 'Mine.']);
    fakeGitHub($this, ['sha1' => skillTarball(['triage/SKILL.md' => $skillMd('Triage', 'Sort tickets.')])]);

    $this->postJson($this->base, ['repo' => 'acme/skills', 'two_way' => true, 'credential_id' => $account->id])->assertCreated();

    expect(Skill::query()->whereNotNull('skill_source_id')->sole()->only(['name', 'source_name']))->toBe(['name' => 'Triage (2)', 'source_name' => 'Triage']);
    $this->getJson($this->base)->assertJsonPath('data.sources.0.pending_changes', []);
});

it('keeps a forced sync while the repository is held', function (): void {
    $source = SkillSource::query()->create(['workspace_id' => $this->workspace->id, 'repo' => 'acme/skills']);
    $lock = Cache::lock(SkillSync::lockName($source->id), 60);
    $lock->get();
    $job = new SyncSkillSourceJob($source->id, force: true)->withFakeQueueInteractions();

    app()->call($job->handle(...));

    $job->assertReleased(10);
    expect($job->uniqueId())->not->toBe(new SyncSkillSourceJob($source->id)->uniqueId());
    $lock->release();
});

it('detaches accounts only when asked, and only where a source works without one', function (): void {
    $account = ConnectorCredential::query()->create(['workspace_id' => $this->workspace->id, 'connector_id' => Connector::query()->where('key', 'github')->sole()->id, 'name' => 'Main', 'data' => ['access_token' => 'gho_1']]);
    $connect = fn (string $repo, bool $twoWay = false): SkillSource => SkillSource::query()->create(['workspace_id' => $this->workspace->id, 'connector_credential_id' => $account->id, 'repo' => $repo, 'two_way' => $twoWay]);
    $public = $connect('acme/public');
    $private = $connect('acme/private');
    $publishing = $connect('acme/publishing', twoWay: true);
    Http::fake([
        'api.github.com/repos/acme/public' => Http::response(['private' => false]),
        'api.github.com/repos/acme/private' => Http::response(['message' => 'Not Found'], 404),
    ]);

    $this->artisan('skills:detach-source-accounts')->assertSuccessful();

    expect($public->refresh()->connector_credential_id)->toBe($account->id);

    $this->artisan('skills:detach-source-accounts', ['--detach' => true])->assertSuccessful();

    expect($public->refresh()->connector_credential_id)->toBeNull()
        ->and($private->refresh()->connector_credential_id)->toBe($account->id)
        ->and($publishing->refresh()->connector_credential_id)->toBe($account->id);

    Http::assertNotSent(fn (Request $request): bool => $request->hasHeader('Authorization'));
});

it('keeps the reason on the source when switching to its fork fails', function (): void {
    $source = SkillSource::query()->create(['workspace_id' => $this->workspace->id, 'repo' => 'acme/skills', 'branch' => 'main', 'status' => SkillSourceStatus::Forking]);
    $source->forceFill(['fork_request' => ['repo' => 'me/skills', 'branch' => 'main', 'credential_id' => (string) Str::uuid()]])->save();
    $reason = 'Reconnect the GitHub account used to create the fork, or cancel this fork connection.';

    $this->postJson("{$this->base}/{$source->id}/fork/complete")->assertUnprocessable()->assertJsonPath('message', $reason);

    expect($source->refresh()->only(['status', 'last_error', 'repo']))->toBe(['status' => SkillSourceStatus::Failed, 'last_error' => $reason, 'repo' => 'acme/skills']);
});
