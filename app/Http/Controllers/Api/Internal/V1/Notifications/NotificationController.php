<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Notifications;

use App\Actions\Notifications\DeleteNotification;
use App\Enums\Notifications\NotificationCategory;
use App\Http\Controllers\Controller;
use App\Http\Resources\Notifications\NotificationResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** List and delete the signed-in user's notifications. */
final class NotificationController extends Controller
{
    /** List notifications, newest first: the inbox, unread, archived or all, by category, workspace or needing action. */
    public function index(Request $request, #[CurrentUser] User $user): JsonResponse
    {
        $request->validate([
            'status' => ['sometimes', 'in:inbox,unread,archived,all'],
            'category' => ['sometimes', 'string'],
            'workspace_id' => ['sometimes', 'string', Rule::when($request->input('workspace_id') !== 'none', ['uuid'])],
            'needs_action' => ['sometimes', 'boolean'],
        ]);

        $query = $user->notifications();
        $status = $request->string('status', $request->boolean('unread') ? 'unread' : 'inbox')->toString();

        match ($status) {
            'inbox' => $query->whereNull('archived_at'),
            'unread' => $query->whereNull('archived_at')->whereNull('read_at'),
            'archived' => $query->whereNotNull('archived_at'),
            default => $query,
        };

        if (NotificationCategory::tryFrom($request->string('category')->toString()) instanceof NotificationCategory) {
            $query->where('category', $request->string('category')->toString());
        }

        if ($request->filled('workspace_id')) {
            $request->string('workspace_id')->toString() === 'none'
                ? $query->whereNull('workspace_id')
                : $query->where('workspace_id', $request->string('workspace_id')->toString());
        }

        if ($request->boolean('needs_action')) {
            $query->needingAction();
        }

        return ApiResponse::paginated(NotificationResource::collection($query->paginate(min(max($request->integer('per_page', 20), 1), 100))));
    }

    /** Delete one notification. */
    public function destroy(#[CurrentUser] User $user, string $notification, DeleteNotification $delete): JsonResponse
    {
        $delete->handle($user->notifications()->findOrFail($notification));

        return ApiResponse::success(message: 'Notification deleted.');
    }
}
