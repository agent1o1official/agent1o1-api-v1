<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Channels;

use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Gate;

/** Start installing the platform Slack app: get the link to Slack's consent screen, good for ten minutes. */
final class SlackInstallController extends Controller
{
    /** Get the link. */
    public function store(Workspace $workspace, #[CurrentUser] User $user): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::ChannelManage]);
        abort_if(blank(config('channels.slack.client_id')), 422, "Slack isn't set up on this server.");

        $state = Crypt::encrypt(['workspace_id' => $workspace->id, 'user_id' => $user->id, 'expires' => time() + 600]);

        return ApiResponse::success(['url' => 'https://slack.com/oauth/v2/authorize?'.http_build_query([
            'client_id' => config('channels.slack.client_id'),
            'scope' => config('channels.slack.scopes'),
            'redirect_uri' => route('hooks.channels.slack-oauth'),
            'state' => $state,
        ])]);
    }
}
