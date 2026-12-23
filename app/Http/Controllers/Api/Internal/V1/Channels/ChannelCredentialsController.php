<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Channels;

use App\Actions\Channels\ReplaceChannelCredentials;
use App\Enums\Workspaces\Permission;
use App\Exceptions\Channels\ChannelConnectFailed;
use App\Http\Controllers\Controller;
use App\Http\Requests\Channels\ReplaceChannelCredentialsRequest;
use App\Http\Resources\Channels\ChannelAccountResource;
use App\Http\Responses\ApiResponse;
use App\Models\Channels\ChannelAccount;
use App\Models\Workspaces\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Replace the keys of a connected account, as after they were rotated or ran out. */
final class ChannelCredentialsController extends Controller
{
    /**
     * Replace them.
     *
     * @throws ChannelConnectFailed
     */
    public function update(ReplaceChannelCredentialsRequest $request, Workspace $workspace, ChannelAccount $account, ReplaceChannelCredentials $replace): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::ChannelManage]);
        abort_if($account->workspace_id !== $workspace->id, 404);

        return ApiResponse::success(['account' => ChannelAccountResource::make($replace->handle($account, $request->credentials()))], 'Keys replaced.');
    }
}
