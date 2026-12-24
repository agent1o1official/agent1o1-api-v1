<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Orb;

use App\Actions\Orb\DeleteThreads;
use App\Enums\Orb\ThreadKind;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Orb\StoreTopicRequest;
use App\Http\Requests\Orb\UpdateThreadRequest;
use App\Http\Resources\Orb\ThreadResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Orb\Thread;
use App\Models\Workspaces\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/** List a member's main thread and topics, start a topic, change one, and delete a topic. */
final class ThreadController extends Controller
{
    /** List them: the main thread first, then topics by latest activity; archived ones only when asked, and tasks' chats live on their task. */
    public function index(Request $request, Workspace $workspace, #[CurrentUser] User $user): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AssistantUse]);

        $threads = Thread::query()
            ->whereBelongsTo($workspace)
            ->whereBelongsTo($user)
            ->where('kind', '!=', ThreadKind::Task)
            ->where(fn (Builder $query): Builder => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->unless($request->boolean('archived'), fn (Builder $query): Builder => $query->whereNull('archived_at'))
            ->orderByRaw("case when kind = 'main' then 0 else 1 end")
            ->latest('last_message_at')
            ->latest()
            ->get();

        return ApiResponse::success(['threads' => ThreadResource::collection($threads)]);
    }

    /** Start a topic, or a private chat that leaves nothing behind and is forgotten after a day. */
    public function store(StoreTopicRequest $request, Workspace $workspace, #[CurrentUser] User $user): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AssistantUse]);

        $private = $request->boolean('private');
        $topic = Thread::query()->create([
            'workspace_id' => $workspace->id,
            'user_id' => $user->id,
            'kind' => $private ? ThreadKind::Private : ThreadKind::Topic,
            'title' => $request->filled('title') ? $request->string('title')->toString() : 'Private chat',
            'expires_at' => $private ? now()->addHours(config()->integer('orb.private_chat_hours')) : null,
            'notes' => $request->filled('notes') ? $request->string('notes')->toString() : null,
        ]);

        return ApiResponse::created(['thread' => ThreadResource::make($topic)], $private ? 'Private chat started.' : 'Topic started.');
    }

    /** Rename a topic, change a thread's notes, or archive or bring back a topic. */
    public function update(UpdateThreadRequest $request, Workspace $workspace, Thread $thread, #[CurrentUser] User $user): JsonResponse
    {
        $this->authorizeThread($workspace, $thread, $user);
        abort_if($thread->kind === ThreadKind::Main && ($request->has('title') || $request->has('archived')), 422, 'The main thread can only have its notes changed.');

        /** @var array<string, mixed> $changes */
        $changes = $request->safe()->only(['title', 'notes']);
        $thread->fill($changes);

        if ($request->has('archived')) {
            $thread->archived_at = $request->boolean('archived') ? now() : null;
        }

        $thread->save();

        return ApiResponse::success(['thread' => ThreadResource::make($thread)], 'Saved.');
    }

    /** Delete a topic and its messages. */
    public function destroy(Workspace $workspace, Thread $thread, #[CurrentUser] User $user, DeleteThreads $delete): Response
    {
        $this->authorizeThread($workspace, $thread, $user);
        abort_if($thread->kind === ThreadKind::Main, 422, 'The main thread can\'t be deleted.');

        $delete->handle(Thread::query()->whereKey($thread->id));

        return ApiResponse::noContent();
    }

    /** Check the thread is the member's own in this workspace, and not a private chat whose time is up. */
    private function authorizeThread(Workspace $workspace, Thread $thread, User $user): void
    {
        Gate::authorize('perform', [$workspace, Permission::AssistantUse]);
        abort_if($thread->workspace_id !== $workspace->id || $thread->user_id !== $user->id || $thread->hasExpired(), 404);
        abort_if($thread->kind === ThreadKind::Task, 422, 'A task\'s chat changes with the task.');
    }
}
