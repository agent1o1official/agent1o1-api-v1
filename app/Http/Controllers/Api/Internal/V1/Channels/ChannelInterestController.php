<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Channels;

use App\Enums\Channels\ChannelKind;
use App\Enums\Workspaces\Permission;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Channels\ChannelInterest;
use App\Models\Workspaces\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/** Ask to hear when a channel that isn't offered yet opens, or stop asking. */
final readonly class ChannelInterestController
{
    /** Ask; someone already told once is told again. */
    public function store(Workspace $workspace, string $kind, #[CurrentUser] User $user): JsonResponse
    {
        ChannelInterest::query()->updateOrCreate(['kind' => ChannelKind::from($kind)->value, 'workspace_id' => $workspace->id, 'user_id' => $user->id], ['notified_at' => null]);

        return ApiResponse::created(null, 'We will tell you when it opens.');
    }

    /** Stop asking. */
    public function destroy(Workspace $workspace, string $kind, #[CurrentUser] User $user): Response
    {
        Gate::authorize('perform', [$workspace, Permission::ChannelView]);
        ChannelInterest::query()->where('kind', $kind)->where('workspace_id', $workspace->id)->where('user_id', $user->id)->delete();

        return ApiResponse::noContent();
    }
}
