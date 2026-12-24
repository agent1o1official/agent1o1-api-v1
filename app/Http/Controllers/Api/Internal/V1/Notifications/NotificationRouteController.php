<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Notifications;

use App\Actions\Notifications\CreateNotificationRoute;
use App\Actions\Notifications\DeleteNotificationRoute;
use App\Actions\Notifications\UpdateNotificationRoute;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Notifications\StoreNotificationRouteRequest;
use App\Http\Resources\Notifications\NotificationRouteResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Notifications\NotificationRoute;
use App\Models\Workspaces\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Manage the rules that send a workspace's notifications to its channels. */
final class NotificationRouteController extends Controller
{
    /** List the rules. */
    public function index(Workspace $workspace): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::NotificationChannelView]);

        return ApiResponse::success(['routes' => NotificationRouteResource::collection(NotificationRoute::query()->where('workspace_id', $workspace->id)->latest()->get())]);
    }

    /** Add a rule. */
    public function store(StoreNotificationRouteRequest $request, Workspace $workspace, #[CurrentUser] User $user, CreateNotificationRoute $create): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::NotificationChannelManage]);

        /** @var array{notification_channel_id: string, event_key?: ?string, category?: ?string, min_severity?: ?string} $details */
        $details = $request->validated();

        return ApiResponse::created(['route' => NotificationRouteResource::make($create->handle($workspace, $user, $details))], 'Notification route created.');
    }

    /** Change a rule. */
    public function update(StoreNotificationRouteRequest $request, Workspace $workspace, NotificationRoute $notificationRoute, UpdateNotificationRoute $update): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::NotificationChannelManage]);

        /** @var array{notification_channel_id?: string, event_key?: ?string, category?: ?string, min_severity?: ?string} $changes */
        $changes = $request->validated();

        return ApiResponse::success(['route' => NotificationRouteResource::make($update->handle($notificationRoute, $changes))], 'Notification route updated.');
    }

    /** Delete a rule. */
    public function destroy(Workspace $workspace, NotificationRoute $notificationRoute, DeleteNotificationRoute $delete): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::NotificationChannelManage]);

        $delete->handle($notificationRoute);

        return ApiResponse::success(message: 'Notification route deleted.');
    }
}
