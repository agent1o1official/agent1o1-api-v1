<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Notifications;

use App\Actions\Notifications\MarkNotificationRead;
use App\Actions\Notifications\MarkNotificationsRead;
use App\Http\Controllers\Controller;
use App\Http\Requests\Notifications\NotificationSelectionRequest;
use App\Http\Resources\Notifications\NotificationResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;

/** Mark notifications read. */
final class ReadNotificationController extends Controller
{
    /** Mark one notification read. */
    public function update(#[CurrentUser] User $user, string $notification, MarkNotificationRead $markRead): JsonResponse
    {
        $row = $markRead->handle($user->notifications()->findOrFail($notification));

        return ApiResponse::success(['notification' => NotificationResource::make($row)], 'Notification marked read.');
    }

    /** Mark the chosen notifications read, or all of them. */
    public function store(NotificationSelectionRequest $request, #[CurrentUser] User $user, MarkNotificationsRead $markRead): JsonResponse
    {
        return ApiResponse::success(['updated' => $markRead->handle($user, $request->toData())], 'Notifications marked read.');
    }
}
