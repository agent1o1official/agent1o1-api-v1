<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Growth;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Requests\Admin\ChangelogEntryRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Notifications\ChangelogEntry;
use App\Services\Admin\Audit\AdminAudit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/** List, show, write and delete changelog entries. */
final readonly class ChangelogEntryController
{
    public function __construct(private AdminAudit $audit) {}

    /** List them with how many people read each, newest first, by status, category or words in the title or version. */
    public function index(AdminRequest $request): JsonResponse
    {
        $request->validate(['status' => ['nullable', Rule::in(ChangelogEntry::STATUSES)], 'category' => ['nullable', Rule::in(array_keys(ChangelogEntry::CATEGORIES))], 'q' => ['nullable', 'string', 'max:100']]);
        $page = ChangelogEntry::query()->withCount('reads')
            ->when($request->filled('status'), fn (Builder $query): Builder => $query->where('status', $request->string('status')->toString()))
            ->when($request->filled('category'), fn (Builder $query): Builder => $query->where('category', $request->string('category')->toString()))
            ->when($request->filled('q'), function (Builder $query) use ($request): void {
                $term = '%'.addcslashes($request->string('q')->trim()->toString(), '\\%_').'%';
                $query->where(fn (Builder $match): Builder => $match->whereLike('title', $term)->orWhereLike('version', $term));
            })
            ->latest()->orderByDesc('id')
            ->paginate($request->perPage());

        return ApiResponse::success(['data' => array_values(array_map(fn (ChangelogEntry $entry): array => $entry->toArray(), $page->items())), 'total' => $page->total()]);
    }

    /** Show one, with how many people read it. */
    public function show(ChangelogEntry $entry): JsonResponse
    {
        return ApiResponse::success($entry->loadCount('reads')->toArray());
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
