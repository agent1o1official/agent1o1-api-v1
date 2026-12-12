<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Notifications;

use App\Http\Controllers\Controller;
use App\Http\Requests\Notifications\NotificationSelectionRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;

/** Archive notifications, and bring them back. */
final class ArchivedNotificationController extends Controller
{
    /** Archive the chosen notifications, marking them read. */
    public function store(NotificationSelectionRequest $request, #[CurrentUser] User $user): JsonResponse
    {
        $updated = $user->notifications()->reorder()->whereKey($request->array('ids'))->whereNull('archived_at')
            ->toBase()->update(['archived_at' => now(), 'read_at' => now(), 'updated_at' => now()]);

        return ApiResponse::success(['updated' => $updated], 'Notifications archived.');
    }

    /** Move the chosen notifications back to the inbox. */
    public function destroy(NotificationSelectionRequest $request, #[CurrentUser] User $user): JsonResponse
    {
        $updated = $user->notifications()->reorder()->whereKey($request->array('ids'))->whereNotNull('archived_at')
            ->toBase()->update(['archived_at' => null, 'updated_at' => now()]);

        return ApiResponse::success(['updated' => $updated], 'Notifications moved back to the inbox.');
    }
}
