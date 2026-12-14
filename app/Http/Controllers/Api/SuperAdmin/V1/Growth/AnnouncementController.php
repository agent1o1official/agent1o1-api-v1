<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Growth;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Requests\Admin\AnnouncementRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Notifications\Announcement;
use App\Services\Admin\Audit\AdminAudit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/** List, write and delete in-app announcements. */
final readonly class AnnouncementController
{
    public function __construct(private AdminAudit $audit) {}

    /** List them, newest first. */
    public function index(): JsonResponse
    {
        return ApiResponse::success(Announcement::query()->latest()->limit(200)->get()->toArray());
    }

    /** Show one. */
    public function show(Announcement $announcement): JsonResponse
    {
        return ApiResponse::success($announcement->toArray());
    }

    /** Write one, unpublished. */
    public function store(AnnouncementRequest $request): JsonResponse
    {
        $announcement = Announcement::query()->create($request->details());
        $this->audit->record($request->admin(), 'announcements.created', $announcement, null, ['title' => $announcement->getAttribute('title')]);

        return ApiResponse::created($announcement->toArray());
    }

    /** Change one. */
    public function update(AnnouncementRequest $request, Announcement $announcement): JsonResponse
    {
        $original = $announcement->getAttributes();
        $announcement->update($request->details());
        $this->audit->recordChanges($request->admin(), 'announcements.updated', $announcement, $original);

        return ApiResponse::success($announcement->toArray());
    }

    /** Delete one. */
    public function destroy(AdminRequest $request, Announcement $announcement): Response
    {
        $this->audit->record($request->admin(), 'announcements.deleted', $announcement, $announcement->only(['title']));
        $announcement->delete();

        return ApiResponse::noContent();
    }
}
