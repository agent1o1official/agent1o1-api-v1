<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Notifications;

use App\Http\Requests\Notifications\IndexChangelogRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Notifications\ChangelogEntry;
use App\Models\Notifications\ChangelogRead;
use App\Services\Notifications\ChangelogFeed;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Show the changelog: to visitors the public entries, to members also theirs. */
final readonly class ChangelogController
{
    public function __construct(private ChangelogFeed $feed) {}

    /** List the entries, newest first, narrowed by the filters given. */
    public function index(IndexChangelogRequest $request): JsonResponse
    {
        $reader = $request->user('api');
        $reader = $reader instanceof User ? $reader : null;
        $page = $request->filter($this->feed->visible($reader))->paginate($request->integer('per_page', 20));
        $read = $this->readIds($reader, $page->items());

        return ApiResponse::success(['data' => array_values(array_map(fn (ChangelogEntry $entry): array => [...$this->fields($entry), 'is_read' => $reader instanceof User ? in_array($entry->id, $read, true) : null], $page->items())), 'total' => $page->total()]);
    }

    /** Show one by its slug, with its body as safe HTML too. */
    public function show(Request $request, string $slug): JsonResponse
    {
        $reader = $request->user('api');
        $reader = $reader instanceof User ? $reader : null;
        $entry = $this->feed->visible($reader)->where('slug', $slug)->firstOrFail();

        return ApiResponse::success([...$this->fields($entry), 'body' => $entry->body, 'body_html' => $entry->bodyHtml(), 'is_read' => $reader instanceof User ? $this->readIds($reader, [$entry]) !== [] : null]);
    }

    /**
     * Get what readers see of an entry in the list.
     *
     * @return array<string, mixed>
     */
    private function fields(ChangelogEntry $entry): array
    {
        return [...$entry->only(['id', 'slug', 'version', 'title', 'summary', 'cover_image_url', 'category', 'is_pinned', 'is_major', 'published_at']), 'category_label' => $entry->categoryLabel(), 'areas' => $entry->areas ?? []];
    }

    /**
     * Get which of the entries the member has read.
     *
     * @param  array<int, ChangelogEntry>  $entries
     *
     * @return list<string>
     */
    private function readIds(?User $reader, array $entries): array
    {
        if (! $reader instanceof User || $entries === []) {
            return [];
        }

        return array_values(ChangelogRead::query()->where('user_id', $reader->id)->whereIn('changelog_entry_id', array_map(fn (ChangelogEntry $entry): string => $entry->id, $entries))->pluck('changelog_entry_id')->map(fn (mixed $id): string => is_string($id) ? $id : '')->all());
    }
}
