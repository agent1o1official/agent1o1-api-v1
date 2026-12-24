<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Channels;

use App\Actions\Channels\CompleteChannelInstall;
use App\Http\Controllers\Controller;
use App\Http\Requests\Channels\CompleteChannelInstallRequest;
use App\Http\Resources\Channels\ChannelAccountResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;

/** Finish installing the platform Slack or Discord app. */
final class ChannelInstallCompletionController extends Controller
{
    /** Exchange the code sent back and save the account, answering with the app path to go back to. */
    public function store(CompleteChannelInstallRequest $request, #[CurrentUser] User $user, CompleteChannelInstall $complete): JsonResponse
    {
        $install = $complete->handle($user, $request->string('state')->toString(), $request->string('code')->toString());

        return ApiResponse::success([
            'account' => ChannelAccountResource::make($install->account->loadCount('conversations')),
            'return_to' => $install->returnTo,
        ], 'Channel connected.');
    }
}
