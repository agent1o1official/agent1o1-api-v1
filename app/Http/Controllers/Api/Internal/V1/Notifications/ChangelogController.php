<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Notifications;

use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Notifications\ChangelogEntry;
use App\Services\Notifications\ChangelogFeed;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Show the changelog: to visitors the public entries, to members also theirs. */
final readonly class ChangelogController
{
    public function __construct(private ChangelogFeed $feed) {}

    /** List the entries, newest first. */
    public function index(Request $request): JsonResponse
    {
        $reader = $request->user('api');
        $page = $this->feed->visible($reader instanceof User ? $reader : null)->paginate(min(50, max(1, $request->integer('per_page', 20))));

        return ApiResponse::success(['data' => array_values(array_map(fn (ChangelogEntry $entry): array => $entry->only(['id', 'slug', 'version', 'title', 'summary', 'cover_image_url', 'category', 'is_pinned', 'is_major', 'published_at']), $page->items())), 'total' => $page->total()]);
    }

    /** Show one by its slug. */
    public function show(Request $request, string $slug): JsonResponse
    {
        $reader = $request->user('api');
        $entry = $this->feed->visible($reader instanceof User ? $reader : null)->where('slug', $slug)->firstOrFail();

        return ApiResponse::success($entry->only(['id', 'slug', 'version', 'title', 'summary', 'body', 'cover_image_url', 'category', 'is_major', 'published_at']));
    }
}
