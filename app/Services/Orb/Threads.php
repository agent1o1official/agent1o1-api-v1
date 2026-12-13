<?php

declare(strict_types=1);

namespace App\Services\Orb;

use App\Enums\Orb\ThreadKind;
use App\Models\Orb\Thread;
use App\Models\Runtime\Session;
use Illuminate\Support\Facades\Cache;

/** Find a member's main thread, made once, and the runtime session that answers any thread. */
final readonly class Threads
{
    /** Get the member's main thread in the workspace, made on first use. */
    public function main(string $workspaceId, string $userId): Thread
    {
        /** @var Thread */
        return Cache::lock("orb-main:{$workspaceId}:{$userId}", 10)->block(5, fn (): Thread => Thread::query()->firstOrCreate(
            ['workspace_id' => $workspaceId, 'user_id' => $userId, 'kind' => ThreadKind::Main],
        ));
    }

    /** Get the runtime session answering a thread, made on its first message. */
    public function session(Thread $thread): Session
    {
        if ($thread->runtimeSession instanceof Session) {
            return $thread->runtimeSession;
        }

        $session = Session::query()->create(['workspace_id' => $thread->workspace_id, 'user_id' => $thread->user_id, 'host' => OrbHost::KEY, 'host_id' => $thread->id, 'title' => $thread->title]);
        $thread->forceFill(['runtime_session_id' => $session->id])->save();
        $thread->setRelation('runtimeSession', $session);

        return $session;
    }
}
