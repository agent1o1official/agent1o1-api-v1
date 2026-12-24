<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Notifications;

use App\Actions\Notifications\ArchiveNotifications;
use App\Actions\Notifications\UnarchiveNotifications;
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
    public function store(NotificationSelectionRequest $request, #[CurrentUser] User $user, ArchiveNotifications $archive): JsonResponse
    {
        return ApiResponse::success(['updated' => $archive->handle($user, $request->toData())], 'Notifications archived.');
    }

    /** Move the chosen notifications back to the inbox. */
    public function destroy(NotificationSelectionRequest $request, #[CurrentUser] User $user, UnarchiveNotifications $unarchive): JsonResponse
    {
        return ApiResponse::success(['updated' => $unarchive->handle($user, $request->toData())], 'Notifications moved back to the inbox.');
    }
}
