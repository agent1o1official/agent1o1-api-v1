<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Channels;

use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Channels\ChannelAccount;
use App\Models\Workspaces\Workspace;
use App\Services\Channels\ChannelManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Show what a connected account still needs pasted into its service: the webhook address and verify token, for those who manage channels. */
final class ChannelSetupController extends Controller
{
    /** Show it; null for an account whose service was pointed here when it was connected. */
    public function show(Workspace $workspace, ChannelAccount $account, ChannelManager $channels): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::ChannelManage]);
        abort_if($account->workspace_id !== $workspace->id, 404);

        return ApiResponse::success(['setup' => $channels->manualSetup($account)]);
    }
}
