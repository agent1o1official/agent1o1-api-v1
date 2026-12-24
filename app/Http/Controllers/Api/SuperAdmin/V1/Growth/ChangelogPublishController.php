<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Growth;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Notifications\ChangelogEntry;
use App\Services\Admin\Growth\Changelog;
use Illuminate\Http\JsonResponse;

/** Publish a changelog entry now or later, or take it back. */
final readonly class ChangelogPublishController
{
    public function __construct(private Changelog $changelog) {}

    /** Publish it, at a later time when given. */
    public function store(AdminRequest $request, ChangelogEntry $entry): JsonResponse
    {
        $request->validate(['at' => ['nullable', 'date', 'after:now']]);

        return ApiResponse::success($this->changelog->publish($request->admin(), $entry, $request->date('at'))->toArray());
    }

    /** Take it back to a draft. */
    public function destroy(AdminRequest $request, ChangelogEntry $entry): JsonResponse
    {
        return ApiResponse::success($this->changelog->unpublish($request->admin(), $entry)->toArray());
    }
}
