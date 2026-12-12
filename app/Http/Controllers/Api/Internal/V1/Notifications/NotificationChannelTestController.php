<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Notifications;

use App\Actions\Notifications\TestNotificationChannel;
use App\Enums\Notifications\DeliveryStatus;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Resources\Notifications\NotificationDeliveryResource;
use App\Http\Responses\ApiResponse;
use App\Models\Notifications\NotificationChannel;
use App\Models\Workspaces\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Send test messages to notification channels. */
final class NotificationChannelTestController extends Controller
{
    /** Send a test now and report whether it arrived. */
    public function store(Workspace $workspace, NotificationChannel $notificationChannel, TestNotificationChannel $testNotificationChannel): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::NotificationChannelManage]);

        $delivery = $testNotificationChannel->handle($notificationChannel);

        return ApiResponse::success(
            ['ok' => $delivery->status === DeliveryStatus::Delivered, 'delivery' => NotificationDeliveryResource::make($delivery)],
            $delivery->status === DeliveryStatus::Delivered ? 'Test delivered.' : 'Test failed.',
        );
    }
}
