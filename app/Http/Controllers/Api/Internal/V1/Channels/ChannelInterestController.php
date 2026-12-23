<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Channels;

use App\Actions\Channels\AskToHearAboutChannel;
use App\Actions\Channels\StopWaitingForChannel;
use App\Enums\Channels\ChannelKind;
use App\Enums\Workspaces\Permission;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/** Ask to hear when a channel that isn't offered yet opens, or stop asking. */
final readonly class ChannelInterestController
{
    /** Ask; someone already told once is told again. */
    public function store(Workspace $workspace, string $kind, #[CurrentUser] User $user, AskToHearAboutChannel $ask): JsonResponse
    {
        $ask->handle($workspace, $user, ChannelKind::from($kind));

        return ApiResponse::created(null, 'We will tell you when it opens.');
    }

    /** Stop asking. */
    public function destroy(Workspace $workspace, string $kind, #[CurrentUser] User $user, StopWaitingForChannel $stopWaiting): Response
    {
        Gate::authorize('perform', [$workspace, Permission::ChannelView]);
        $stopWaiting->handle($workspace, $user, ChannelKind::from($kind));

        return ApiResponse::noContent();
    }
}
