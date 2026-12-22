<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Channels;

use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Resources\Channels\ChannelConversationResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Channels\ChannelAccount;
use App\Models\Channels\ChannelConversation;
use App\Models\Workspaces\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** List an account's conversations and read one with its messages. */
final class ChannelConversationController extends Controller
{
    /** List them, latest activity first. */
    public function index(Request $request, Workspace $workspace, ChannelAccount $account, #[CurrentUser] User $user): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::ChannelView]);
        abort_if($account->workspace_id !== $workspace->id, 404);

        $conversations = $account->conversations()->visibleTo($user)->with('identity')->latest('last_inbound_at')->latest('id')->cursorPaginate(min(100, max(1, $request->integer('per_page', 25))))->withQueryString();

        return ApiResponse::cursorPaginated(ChannelConversationResource::collection($conversations));
    }

    /** Show one with its latest messages. */
    public function show(Workspace $workspace, ChannelAccount $account, ChannelConversation $conversation, #[CurrentUser] User $user): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::ChannelView]);
        abort_if($account->workspace_id !== $workspace->id || $conversation->account_id !== $account->id, 404);
        abort_unless($account->conversations()->visibleTo($user)->whereKey($conversation->id)->exists(), 404);

        return ApiResponse::success(['conversation' => ChannelConversationResource::make($conversation->load(['identity', 'messages' => fn (HasMany $query): HasMany => $query->latest()->latest('id')->limit(100)]))]);
    }
}
