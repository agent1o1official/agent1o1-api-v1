<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Notifications;

use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Notifications\NotificationChannel;
use App\Models\Workspaces\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Rotate webhook signing secrets. */
final class NotificationChannelSecretController extends Controller
{
    /** Replace the secret; the new one is shown this once and the old one stops at once. */
    public function update(Workspace $workspace, NotificationChannel $notificationChannel): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::NotificationChannelManage]);

        $notificationChannel->forceFill(['signing_secret' => NotificationChannel::newSigningSecret()])->save();

        return ApiResponse::success(['signing_secret' => $notificationChannel->signing_secret], 'Signing secret rotated.');
    }
}
