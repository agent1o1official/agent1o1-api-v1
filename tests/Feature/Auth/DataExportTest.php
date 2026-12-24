<?php

declare(strict_types=1);

use App\Enums\Auth\DataExportStatus;
use App\Enums\Orb\MessageRole;
use App\Enums\Orb\ThreadKind;
use App\Jobs\Auth\BuildDataExportJob;
use App\Models\Auth\DataExport;
use App\Models\Auth\User;
use App\Models\Orb\Thread;
use App\Models\Workflows\Workflow;
use App\Models\Workspaces\Workspace;
use App\Notifications\Auth\DataExportReady;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

it('gives someone a copy of their own data for a week, and only to them', function (): void {
    Notification::fake();
    Storage::fake(config()->string('filesystems.default'));
    $workspace = Workspace::factory()->create();
    $owner = $workspace->owner;
    $colleague = User::factory()->create();
    Workflow::query()->create(['workspace_id' => $workspace->id, 'name' => 'Mine', 'slug' => 'mine', 'created_by' => $owner->id]);
    Workflow::query()->create(['workspace_id' => $workspace->id, 'name' => 'Theirs', 'slug' => 'theirs', 'created_by' => $colleague->id]);
    foreach ([[$owner, 'my secret plan'], [$colleague, 'their secret plan']] as [$person, $text]) {
        Thread::query()->create(['workspace_id' => $workspace->id, 'user_id' => $person->id, 'kind' => ThreadKind::Main])->messages()->create(['role' => MessageRole::User, 'kind' => 'text', 'source' => 'web', 'content' => $text]);
    }
    Passport::actingAs($owner);

    $id = $this->postJson('/api/v1/user/data-exports')->assertStatus(202)->assertJsonPath('data.export.downloadable', true)->json('data.export.id');
    Notification::assertSentToTimes($owner, DataExportReady::class, 1);

    $export = DataExport::query()->findOrFail($id);
    $zip = new ZipArchive;
    $zip->open(Storage::disk($export->disk)->path($export->path));
    $all = '';
    for ($index = 0; $index < $zip->numFiles; $index++) {
        $all .= $zip->getFromIndex($index);
    }

    expect($zip->locateName('profile.json'))->not->toBeFalse()
        ->and($zip->locateName('content/agent_conversations.json'))->not->toBeFalse()
        ->and($all)->toContain('Mine')->toContain('my secret plan')->not->toContain('Theirs')->not->toContain('their secret plan')->not->toContain($owner->password);

    $this->get("/api/v1/user/data-exports/{$id}/download")->assertOk()->assertDownload();
    Passport::actingAs($colleague);
    $this->getJson("/api/v1/user/data-exports/{$id}/download")->assertNotFound();

    $this->travel(8)->days();
    $this->artisan('data-exports:expire')->assertSuccessful();
    Passport::actingAs($owner);
    $this->getJson("/api/v1/user/data-exports/{$id}/download")->assertStatus(410);
    expect($export->refresh()->status)->toBe(DataExportStatus::Expired)
        ->and(Storage::disk(config()->string('filesystems.default'))->allFiles())->toBe([]);
});

it('makes one export at a time', function (): void {
    $user = User::factory()->create();
    Passport::actingAs($user);
    $waiting = DataExport::query()->create(['user_id' => $user->id]);

    $this->postJson('/api/v1/user/data-exports')->assertStatus(202)->assertJsonPath('data.export.id', $waiting->id);
    $this->getJson('/api/v1/user/data-exports')->assertOk()->assertJsonCount(1, 'data.exports');
});

it('marks an export failed when its worker was stopped mid-build, so a new one can be asked for', function (): void {
    Queue::fake();
    $user = User::factory()->create();
    Passport::actingAs($user);
    $id = $this->postJson('/api/v1/user/data-exports')->assertStatus(202)->json('data.export.id');

    new BuildDataExportJob($id)->failed();

    expect(DataExport::query()->findOrFail($id)->status)->toBe(DataExportStatus::Failed);
    $this->postJson('/api/v1/user/data-exports')->assertStatus(202)->assertJsonPath('data.export.id', fn (string $newId): bool => $newId !== $id);
});
