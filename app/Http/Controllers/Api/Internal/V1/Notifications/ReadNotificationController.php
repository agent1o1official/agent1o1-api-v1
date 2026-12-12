<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Notifications;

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
    public function update(#[CurrentUser] User $user, string $notification): JsonResponse
    {
        $row = $user->notifications()->findOrFail($notification);
        $row->markAsRead();

        return ApiResponse::success(['notification' => NotificationResource::make($row)], 'Notification marked read.');
    }

    /** Mark the chosen notifications read, or all of them. */
    public function store(NotificationSelectionRequest $request, #[CurrentUser] User $user): JsonResponse
    {
        $query = $user->notifications()->reorder()->whereNull('read_at');

        if (! $request->boolean('all')) {
            $query->whereKey($request->array('ids'));
        }

        if ($request->filled('category')) {
            $query->where('category', $request->string('category')->toString());
        }

        if ($request->filled('workspace_id')) {
            $query->where('workspace_id', $request->string('workspace_id')->toString());
        }

        return ApiResponse::success(['updated' => $query->toBase()->update(['read_at' => now(), 'updated_at' => now()])], 'Notifications marked read.');
    }
}
