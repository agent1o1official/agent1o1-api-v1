<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Growth;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Notifications\Announcement;
use App\Services\Admin\Audit\AdminAudit;
use Illuminate\Http\JsonResponse;

/** Show an announcement in the app, or end it. */
final readonly class AnnouncementPublishController
{
    public function __construct(private AdminAudit $audit) {}

    /** Show it. */
    public function store(AdminRequest $request, Announcement $announcement): JsonResponse
    {
        $announcement->update(['published_at' => now()]);
        $this->audit->record($request->admin(), 'announcements.published', $announcement);

        return ApiResponse::success($announcement->toArray(), 'Announcement live.');
    }

    /** End it now. */
    public function destroy(AdminRequest $request, Announcement $announcement): JsonResponse
    {
        $announcement->update(['ends_at' => now()]);
        $this->audit->record($request->admin(), 'announcements.ended', $announcement);

        return ApiResponse::success($announcement->toArray(), 'Announcement ended.');
    }
}
