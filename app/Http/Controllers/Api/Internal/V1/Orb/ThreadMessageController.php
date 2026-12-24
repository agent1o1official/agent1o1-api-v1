<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Orb;

use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Resources\Orb\MessageResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Orb\Thread;
use App\Models\Workspaces\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Read a thread's messages, newest first, a page at a time. */
final class ThreadMessageController extends Controller
{
    /** List them. */
    public function index(Request $request, Workspace $workspace, Thread $thread, #[CurrentUser] User $user): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AssistantUse]);
        abort_if($thread->workspace_id !== $workspace->id || $thread->user_id !== $user->id || $thread->hasExpired(), 404);

        $messages = $thread->messages()->latest()->latest('id')->cursorPaginate(min(100, max(1, $request->integer('per_page', 50))))->withQueryString();

        return ApiResponse::cursorPaginated(MessageResource::collection($messages));
    }
}
