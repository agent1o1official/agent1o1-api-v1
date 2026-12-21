<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Channels;

use App\Actions\Channels\UnlinkChannelIdentity;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Channels\ChannelIdentity;
use App\Models\Workspaces\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** List and unlink the signed-in member's linked accounts on the workspace's messaging services. */
final class ChannelIdentityController extends Controller
{
    /** List them. */
    public function index(Workspace $workspace, #[CurrentUser] User $user): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::ChannelView]);

        $identities = ChannelIdentity::query()->with('account')->whereBelongsTo($user)->whereHas('account', fn (Builder $query): Builder => $query->whereBelongsTo($workspace))->get();

        return ApiResponse::success(['identities' => $identities->map(fn (ChannelIdentity $identity): array => [
            'id' => $identity->id,
            'kind' => $identity->account->kind->value,
            'account' => $identity->account->name,
            'display_name' => $identity->display_name,
            'linked_at' => $identity->linked_at,
        ])->all()]);
    }

    /** Unlink one: the member's own, or any for someone who manages channels. */
    public function destroy(Workspace $workspace, ChannelIdentity $identity, #[CurrentUser] User $user, UnlinkChannelIdentity $unlink): JsonResponse
    {
        abort_if($identity->account->workspace_id !== $workspace->id, 404);
        Gate::authorize('perform', [$workspace, $identity->user_id === $user->id ? Permission::ChannelView : Permission::ChannelManage]);

        $unlink->handle($identity);

        return ApiResponse::success([], 'Unlinked.');
    }
}
