<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Notifications;

use App\Actions\Workspaces\RecordAuditEvent;
use App\Enums\Workspaces\AuditAction;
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
    public function store(StoreNotificationChannelRequest $request, Workspace $workspace, #[CurrentUser] User $user, RecordAuditEvent $recordAuditEvent): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::NotificationChannelManage]);

        $channel = NotificationChannel::query()->create([
            ...$request->channelAttributes(),
            'workspace_id' => $workspace->id,
            'created_by' => $user->id,
        ]);

        $recordAuditEvent->handle($workspace, AuditAction::NotificationChannelCreated, $channel, ['type' => $channel->type->value, 'name' => $channel->name]);

        return ApiResponse::created(['channel' => NotificationChannelResource::make($channel), 'signing_secret' => $channel->signing_secret], 'Notification channel created.');
    }

    /** Change a channel; switching it back on clears its failures. */
    public function update(StoreNotificationChannelRequest $request, Workspace $workspace, NotificationChannel $notificationChannel, RecordAuditEvent $recordAuditEvent): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::NotificationChannelManage]);

        $notificationChannel->fill($request->channelAttributes());

        if ($request->boolean('is_active') && $notificationChannel->isDirty('is_active')) {
            $notificationChannel->forceFill(['consecutive_failures' => 0, 'disabled_at' => null]);
        }

        $changed = array_keys($notificationChannel->getDirty());
        $notificationChannel->save();

        if ($changed !== []) {
            $recordAuditEvent->handle($workspace, AuditAction::NotificationChannelUpdated, $notificationChannel, ['type' => $notificationChannel->type->value, 'name' => $notificationChannel->name, 'changed' => array_values(array_diff($changed, ['config', 'signing_secret', 'updated_at']))]);
        }

        return ApiResponse::success(['channel' => NotificationChannelResource::make($notificationChannel)], 'Notification channel updated.');
    }

    /** Delete a channel, with its rules and history. */
    public function destroy(Workspace $workspace, NotificationChannel $notificationChannel, RecordAuditEvent $recordAuditEvent): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::NotificationChannelManage]);

        $notificationChannel->delete();

        $recordAuditEvent->handle($workspace, AuditAction::NotificationChannelDeleted, $notificationChannel, ['type' => $notificationChannel->type->value, 'name' => $notificationChannel->name]);

        return ApiResponse::success(message: 'Notification channel deleted.');
    }
}
