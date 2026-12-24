<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Notifications;

use App\Actions\Notifications\CreateNotificationChannel;
use App\Actions\Notifications\DeleteNotificationChannel;
use App\Actions\Notifications\UpdateNotificationChannel;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Notifications\StoreNotificationChannelRequest;
use App\Http\Resources\Notifications\NotificationChannelResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Notifications\NotificationChannel;
use App\Models\Workspaces\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Manage a workspace's notification channels. */
final class NotificationChannelController extends Controller
{
    /** List the channels. */
    public function index(Workspace $workspace): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::NotificationChannelView]);

        return ApiResponse::success(['channels' => NotificationChannelResource::collection(NotificationChannel::query()->where('workspace_id', $workspace->id)->latest()->get())]);
    }

    /** Add a channel; its webhook signing secret is shown this once. */
    public function store(StoreNotificationChannelRequest $request, Workspace $workspace, #[CurrentUser] User $user, CreateNotificationChannel $create): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::NotificationChannelManage]);

        $channel = $create->handle($workspace, $user, $request->toData());

        return ApiResponse::created(['channel' => NotificationChannelResource::make($channel), 'signing_secret' => $channel->signing_secret], 'Notification channel created.');
    }

    /** Change a channel; switching it back on clears its failures. */
    public function update(StoreNotificationChannelRequest $request, Workspace $workspace, NotificationChannel $notificationChannel, UpdateNotificationChannel $update): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::NotificationChannelManage]);

        return ApiResponse::success(['channel' => NotificationChannelResource::make($update->handle($workspace, $notificationChannel, $request->toData()))], 'Notification channel updated.');
    }

    /** Delete a channel, with its rules and history. */
    public function destroy(Workspace $workspace, NotificationChannel $notificationChannel, DeleteNotificationChannel $delete): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::NotificationChannelManage]);

        $delete->handle($workspace, $notificationChannel);

        return ApiResponse::success(message: 'Notification channel deleted.');
    }
}
