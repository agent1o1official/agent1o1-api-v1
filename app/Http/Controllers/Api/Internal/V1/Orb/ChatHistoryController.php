<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Orb;

use App\Actions\Orb\DeleteChatHistory;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Delete all of a member's chats with Orb; they confirm by sending confirm: true. */
final class ChatHistoryController extends Controller
{
    /** Delete it. */
    public function destroy(Request $request, Workspace $workspace, #[CurrentUser] User $user, DeleteChatHistory $delete): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AssistantUse]);
        $request->validate(['confirm' => ['required', 'accepted']]);

        return ApiResponse::success(['deleted_chats' => $delete->handle($workspace, $user)], 'Your chat history is deleted.');
    }
}
