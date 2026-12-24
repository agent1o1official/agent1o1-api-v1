<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Channels;

use App\Enums\Channels\ChannelKind;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use App\Services\Channels\ChannelInstalls;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Start installing the platform Slack app: get the link to Slack's consent screen, good for ten minutes. */
final class SlackInstallController extends Controller
{
    /** Get the link; the member comes back to `return_to`, a path in the app, or to the channel settings. */
    public function store(Request $request, Workspace $workspace, #[CurrentUser] User $user, ChannelInstalls $installs): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::ChannelManage]);
        $request->validate(['return_to' => ['sometimes', 'nullable', 'string', 'max:500', 'regex:#^/(?![/\\\\])[^\\\\]*$#']]);
        abort_if(blank(config('channels.slack.client_id')), 422, "Slack isn't set up on this server.");

        $state = $installs->start(ChannelKind::Slack, $workspace, $user, $request->filled('return_to') ? $request->string('return_to')->toString() : null);

        return ApiResponse::success(['url' => 'https://slack.com/oauth/v2/authorize?'.http_build_query([
            'client_id' => config('channels.slack.client_id'),
            'scope' => config('channels.slack.scopes'),
            'redirect_uri' => route('hooks.channels.slack-oauth'),
            'state' => $state,
        ])]);
    }
}
