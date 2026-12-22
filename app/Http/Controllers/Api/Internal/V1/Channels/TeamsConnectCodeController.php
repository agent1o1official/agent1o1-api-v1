<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Channels;

use App\Enums\Channels\ChannelKind;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use App\Services\Channels\ChannelAvailability;
use App\Services\Channels\Drivers\TeamsDriver;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/** Issue a code that connects a Teams organisation to the workspace when sent to the bot, good for thirty minutes. */
final class TeamsConnectCodeController extends Controller
{
    /** Issue one. */
    public function store(Workspace $workspace, #[CurrentUser] User $user, ChannelAvailability $availability): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::ChannelManage]);
        abort_if(blank(config('channels.teams.app_id')), 422, "Teams isn't set up on this server.");
        $availability->assertCanConnect(ChannelKind::Teams, $workspace);

        $code = Str::upper(Str::random(8));
        Cache::put(TeamsDriver::codeKey($code), ['workspace_id' => $workspace->id, 'user_id' => $user->id], now()->addMinutes(TeamsDriver::CODE_MINUTES));

        return ApiResponse::success(['code' => $code, 'instruction' => "Send the bot \"connect {$code}\" in Teams.", 'expires_in_minutes' => TeamsDriver::CODE_MINUTES]);
    }
}
