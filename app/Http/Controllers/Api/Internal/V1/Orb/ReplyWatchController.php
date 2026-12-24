<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Orb;

use App\Enums\Orb\ReplyWatchStatus;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Orb\ReplyWatch;
use App\Models\Workspaces\Workspace;
use App\Services\Orb\Inbox\ReplyWatches;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/** The email threads a member has Orb watch for a reply. */
final class ReplyWatchController extends Controller
{
    /** List the ones still waiting, soonest reminder first. */
    public function index(Workspace $workspace, #[CurrentUser] User $user, ReplyWatches $watches): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AssistantUse]);

        return ApiResponse::success(['watches' => $watches->waiting($workspace->id, $user->id)->oldest('remind_at')->get()->map(fn (ReplyWatch $watch): array => $watch->only(['id', 'mail_thread_id', 'subject', 'note', 'remind_at', 'created_at']))]);
    }

    /** Stop watching one. */
    public function destroy(Workspace $workspace, ReplyWatch $watch, #[CurrentUser] User $user): Response
    {
        Gate::authorize('perform', [$workspace, Permission::AssistantUse]);
        abort_if($watch->workspace_id !== $workspace->id || $watch->user_id !== $user->id || $watch->status !== ReplyWatchStatus::Waiting, 404);

        $watch->update(['status' => ReplyWatchStatus::Stopped]);

        return ApiResponse::noContent();
    }
}
