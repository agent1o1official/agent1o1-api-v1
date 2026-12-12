<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Notifications;

use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Resources\Notifications\NotificationDeliveryResource;
use App\Http\Responses\ApiResponse;
use App\Models\Notifications\NotificationChannel;
use App\Models\Workspaces\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Show what was posted to a channel. */
final class NotificationDeliveryController extends Controller
{
    /** List the channel's deliveries, newest first. */
    public function index(Workspace $workspace, NotificationChannel $notificationChannel): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::NotificationChannelView]);

        return ApiResponse::paginated(NotificationDeliveryResource::collection($notificationChannel->deliveries()->latest()->paginate(25)));
    }
}
