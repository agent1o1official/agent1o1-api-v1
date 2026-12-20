<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Growth;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Requests\Admin\ChangelogEntryRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Notifications\ChangelogEntry;
use App\Services\Admin\Audit\AdminAudit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/** List, show, write and delete changelog entries. */
final readonly class ChangelogEntryController
{
    public function __construct(private AdminAudit $audit) {}

    /** List them, newest first. */
    public function index(AdminRequest $request): JsonResponse
    {
        $page = ChangelogEntry::query()->latest()->paginate($request->perPage());

        return ApiResponse::success(['data' => array_values(array_map(fn (ChangelogEntry $entry): array => $entry->toArray(), $page->items())), 'total' => $page->total()]);
    }

    /** Show one. */
    public function show(ChangelogEntry $entry): JsonResponse
    {
        return ApiResponse::success($entry->toArray());
    }

    /** Write a draft, with a slug made from the title when none is given. */
    public function store(ChangelogEntryRequest $request): JsonResponse
    {
        $details = $request->details();
        $entry = ChangelogEntry::query()->create([...$details, 'slug' => $details['slug'] ?? ChangelogEntry::uniqueSlug($request->string('title')->toString()), 'status' => 'draft']);
        $this->audit->record($request->admin(), 'changelog.created', $entry, null, ['title' => $entry->getAttribute('title')]);

        return ApiResponse::created($entry->toArray());
    }

    /** Change one; its slug is fixed once it has been published, so links to it keep working. */
    public function update(ChangelogEntryRequest $request, ChangelogEntry $entry): JsonResponse
    {
        $original = $entry->getAttributes();
        $entry->update($request->details());
        $this->audit->recordChanges($request->admin(), 'changelog.updated', $entry, $original);

        return ApiResponse::success($entry->toArray());
    }

    /** Delete one. */
    public function destroy(AdminRequest $request, ChangelogEntry $entry): Response
    {
        $this->audit->record($request->admin(), 'changelog.deleted', $entry, $entry->only(['title', 'status']));
        $entry->delete();

        return ApiResponse::noContent();
    }
}
