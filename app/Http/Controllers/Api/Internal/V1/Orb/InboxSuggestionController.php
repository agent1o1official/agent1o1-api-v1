<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Orb;

use App\Actions\Orb\OpenInboxSuggestion;
use App\Enums\Workspaces\Permission;
use App\Exceptions\Orb\OrbUnavailable;
use App\Http\Controllers\Controller;
use App\Http\Resources\Orb\MessageResource;
use App\Http\Resources\Orb\ThreadResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Orb\Inbox;
use App\Models\Orb\InboxMessage;
use App\Models\Workspaces\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Take up a reply Orb suggested for an email in a chat of its own. */
final class InboxSuggestionController extends Controller
{
    /**
     * Open the chat and start on the reply.
     *
     * @throws OrbUnavailable
     */
    public function store(Request $request, Workspace $workspace, InboxMessage $message, #[CurrentUser] User $user, OpenInboxSuggestion $open): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AssistantUse]);
        abort_unless(Inbox::query()->whereKey($message->inbox_id)->where('workspace_id', $workspace->id)->where('user_id', $user->id)->exists(), 404);
        $request->validate(['note' => ['nullable', 'string', 'max:2000']]);

        $sent = $open->handle($workspace, $user, $message, $request->filled('note') ? $request->string('note')->toString() : null)->loadMissing('thread');

        return ApiResponse::created(['thread' => ThreadResource::make($sent->thread), 'message' => MessageResource::make($sent)], 'Chat opened.');
    }
}
