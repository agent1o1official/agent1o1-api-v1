<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Notifications;

use App\Actions\Notifications\DeleteNotifications;
use App\Http\Controllers\Controller;
use App\Http\Requests\Notifications\NotificationSelectionRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;

/** Delete many notifications at once. */
final class DeletedNotificationController extends Controller
{
    /** Delete the chosen notifications for good; choosing all of them empties the archive and never touches the inbox. */
    public function store(NotificationSelectionRequest $request, #[CurrentUser] User $user, DeleteNotifications $delete): JsonResponse
    {
        return ApiResponse::success(['deleted' => $delete->handle($user, $request->toData())], 'Notifications deleted.');
    }
}
