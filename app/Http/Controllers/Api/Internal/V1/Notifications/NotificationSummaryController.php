<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Notifications;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Notifications\InboxNotification;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;

/** Count unread notifications for the bell. */
final class NotificationSummaryController extends Controller
{
    /** Count unread notifications, those needing action, and by category and workspace. */
    public function show(#[CurrentUser] User $user): JsonResponse
    {
        $unread = fn () => $user->notifications()->reorder()->whereNull('read_at')->whereNull('archived_at');

        return ApiResponse::success([
            'unread' => $unread()->count(),
            'needs_action' => $unread()->needingAction()->count(),
            'by_category' => (object) $unread()->selectRaw('category, count(*) as aggregate')->groupBy('category')->get()
                ->mapWithKeys(fn (InboxNotification $row): array => [$row->category->value => $this->count($row)])->all(),
            'by_workspace' => (object) $unread()->selectRaw('workspace_id, count(*) as aggregate')->groupBy('workspace_id')->get()
                ->mapWithKeys(fn (InboxNotification $row): array => [$row->workspace_id ?? 'none' => $this->count($row)])->all(),
        ]);
    }

    /** Read a grouped row's count. */
    private function count(InboxNotification $row): int
    {
        $aggregate = $row->getAttribute('aggregate');

        return is_numeric($aggregate) ? (int) $aggregate : 0;
    }
}
