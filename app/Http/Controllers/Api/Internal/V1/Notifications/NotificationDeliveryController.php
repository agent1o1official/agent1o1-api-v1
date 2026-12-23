<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Notifications;

use App\Enums\Notifications\DeliveryStatus;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Resources\Notifications\NotificationDeliveryResource;
use App\Http\Responses\ApiResponse;
use App\Models\Notifications\NotificationChannel;
use App\Models\Workspaces\Workspace;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Show what was posted to a channel. */
final class NotificationDeliveryController extends Controller
{
    /** List the channel's deliveries, newest first, or only those with one status. */
    public function index(Request $request, Workspace $workspace, NotificationChannel $notificationChannel): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::NotificationChannelView]);
        $request->validate(['status' => ['sometimes', Rule::enum(DeliveryStatus::class)]]);

        $deliveries = $notificationChannel->deliveries()
            ->when($request->enum('status', DeliveryStatus::class), fn (Builder $query, DeliveryStatus $status): Builder => $query->where('status', $status))
            ->latest()
            ->paginate(25);

        return ApiResponse::paginated(NotificationDeliveryResource::collection($deliveries));
    }
}
