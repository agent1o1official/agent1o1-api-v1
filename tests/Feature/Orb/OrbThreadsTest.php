<?php

declare(strict_types=1);

use App\Models\Orb\Thread;
use App\Models\Runtime\Session;
use App\Models\Workspaces\Workspace;
use App\Services\Orb\Threads;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('gives two copies of one thread the same session, however late the second asks', function (): void {
    $workspace = Workspace::factory()->create();
    $threads = resolve(Threads::class);
    $thread = $threads->main($workspace->id, $workspace->owner_id);
    $first = Thread::query()->findOrFail($thread->id);
    $second = Thread::query()->findOrFail($thread->id);

    $started = $threads->session($first);
    $other = $threads->session($second);

    expect($other->id)->toBe($started->id)
        ->and(Session::query()->count())->toBe(1)
        ->and($second->runtime_session_id)->toBe($started->id);
});
