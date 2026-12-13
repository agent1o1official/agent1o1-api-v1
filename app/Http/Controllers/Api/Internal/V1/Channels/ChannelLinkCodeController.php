<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Channels;

use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use App\Services\Channels\ChannelLinkCodes;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Issue the signed-in member a code to link their account on a messaging service. */
final class ChannelLinkCodeController extends Controller
{
    /** Issue one. */
    public function store(Workspace $workspace, #[CurrentUser] User $user, ChannelLinkCodes $codes): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::ChannelView]);

        $code = $codes->issue($workspace, $user);

        return ApiResponse::success(['code' => $code, 'instruction' => "Send \"link {$code}\" to the bot from the account you want to link.", 'expires_in_minutes' => ChannelLinkCodes::VALID_MINUTES]);
    }
}
