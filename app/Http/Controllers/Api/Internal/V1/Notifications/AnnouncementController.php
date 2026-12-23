<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Notifications;

use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Notifications\Announcement;
use App\Models\Notifications\AnnouncementDismissal;
use App\Services\Notifications\Announcements;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Show the signed-in member the announcements meant for them, and let them close one. */
final readonly class AnnouncementController
{
    public function __construct(private Announcements $announcements) {}

    /** List them. */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        return ApiResponse::success($user instanceof User ? array_map(fn (Announcement $announcement): array => $announcement->only(['id', 'type', 'severity', 'title', 'body', 'cta_label', 'cta_url', 'dismissible', 'blocks_writes', 'read_only_message', 'starts_at', 'ends_at']), $this->announcements->for($user)) : []);
    }

    /** Close one for good. */
    public function destroy(Request $request, Announcement $announcement): Response
    {
        $user = $request->user();

        if ($user instanceof User && (bool) $announcement->getAttribute('dismissible')) {
            AnnouncementDismissal::query()->firstOrCreate(['announcement_id' => $announcement->id, 'user_id' => $user->id], ['dismissed_at' => now()]);
        }

        return ApiResponse::noContent();
    }
}
