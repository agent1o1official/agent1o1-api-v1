<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Growth;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Notifications\ChangelogEntry;
use App\Services\Admin\Audit\AdminAudit;
use Illuminate\Http\JsonResponse;

/** Archive a changelog entry so readers no longer see it, or bring it back as a draft. */
final readonly class ChangelogArchiveController
{
    public function __construct(private AdminAudit $audit) {}

    /** Archive it. */
    public function store(AdminRequest $request, ChangelogEntry $entry): JsonResponse
    {
        $entry->update(['status' => 'archived', 'archived_at' => now()]);
        $this->audit->record($request->admin(), 'changelog.archived', $entry);

        return ApiResponse::success($entry->toArray());
    }

    /** Bring it back as a draft. */
    public function destroy(AdminRequest $request, ChangelogEntry $entry): JsonResponse
    {
        $entry->update(['status' => 'draft', 'archived_at' => null, 'published_at' => null]);
        $this->audit->record($request->admin(), 'changelog.unarchived', $entry);

        return ApiResponse::success($entry->toArray());
    }
}
