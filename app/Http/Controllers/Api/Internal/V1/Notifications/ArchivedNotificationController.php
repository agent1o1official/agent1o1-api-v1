<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Notifications;

use App\Http\Controllers\Controller;
use App\Http\Requests\Notifications\NotificationSelectionRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Notifications\InboxNotification;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Http\JsonResponse;

/** Archive notifications, and bring them back. */
final class ArchivedNotificationController extends Controller
{
    /** Archive the chosen notifications, marking them read. */
    public function store(NotificationSelectionRequest $request, #[CurrentUser] User $user): JsonResponse
    {
        $updated = $this->selected($request, $user)->whereNull('archived_at')
            ->toBase()->update(['archived_at' => now(), 'read_at' => now(), 'updated_at' => now()]);

        return ApiResponse::success(['updated' => $updated], 'Notifications archived.');
    }

    /** Move the chosen notifications back to the inbox. */
    public function destroy(NotificationSelectionRequest $request, #[CurrentUser] User $user): JsonResponse
    {
        $updated = $this->selected($request, $user)->whereNotNull('archived_at')
            ->toBase()->update(['archived_at' => null, 'updated_at' => now()]);

        return ApiResponse::success(['updated' => $updated], 'Notifications moved back to the inbox.');
    }

    /**
     * Get the user's notifications the request chose: by ids or all of them, in the category or workspace given.
     *
     * @return MorphMany<InboxNotification, User>
     */
    private function selected(NotificationSelectionRequest $request, User $user): MorphMany
    {
        $query = $user->notifications()->reorder();

        if (! $request->boolean('all')) {
            $query->whereKey($request->array('ids'));
        }

        if ($request->filled('category')) {
            $query->where('category', $request->string('category')->toString());
        }

        if ($request->filled('workspace_id')) {
            $query->where('workspace_id', $request->string('workspace_id')->toString());
        }

        return $query;
    }
}
