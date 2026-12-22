<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Notifications;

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
    public function store(StoreNotificationRouteRequest $request, Workspace $workspace, #[CurrentUser] User $user): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::NotificationChannelManage]);

        $route = NotificationRoute::query()->create([...$request->validated(), 'workspace_id' => $workspace->id, 'created_by' => $user->id]);

        return ApiResponse::created(['route' => NotificationRouteResource::make($route)], 'Notification route created.');
    }

    /** Change a rule. */
    public function update(StoreNotificationRouteRequest $request, Workspace $workspace, NotificationRoute $notificationRoute): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::NotificationChannelManage]);

        $changes = $request->validated();

        // A rule names an event or a category, and the event wins, so choosing one clears the other.
        if (isset($changes['event_key'])) {
            $changes['category'] = null;
        } elseif (isset($changes['category'])) {
            $changes['event_key'] = null;
        }

        $notificationRoute->update($changes);

        return ApiResponse::success(['route' => NotificationRouteResource::make($notificationRoute)], 'Notification route updated.');
    }

    /** Delete a rule. */
    public function destroy(Workspace $workspace, NotificationRoute $notificationRoute): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::NotificationChannelManage]);

        $notificationRoute->delete();

        return ApiResponse::success(message: 'Notification route deleted.');
    }
}
