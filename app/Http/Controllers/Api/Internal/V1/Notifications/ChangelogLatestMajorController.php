<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Notifications;

use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Notifications\ChangelogEntry;
use App\Models\Notifications\ChangelogRead;
use App\Services\Notifications\ChangelogFeed;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Show the newest major release the reader may see, and whether a signed-in reader has read it, for a "what's new" prompt. */
final readonly class ChangelogLatestMajorController
{
    public function __construct(private ChangelogFeed $feed) {}

    /** Show it, or nothing when there is none. */
    public function show(Request $request): JsonResponse
    {
        $reader = $request->user('api');
        $reader = $reader instanceof User ? $reader : null;
        $entry = $this->feed->visible($reader)->where('is_major', true)->reorder()->latest('published_at')->first();

        if (! $entry instanceof ChangelogEntry) {
            return ApiResponse::success(['entry' => null]);
        }

        return ApiResponse::success([
            'entry' => $entry->only(['id', 'slug', 'version', 'title', 'summary', 'cover_image_url', 'category', 'published_at']),
            'read' => $reader instanceof User && ChangelogRead::query()->where('user_id', $reader->id)->where('changelog_entry_id', $entry->id)->exists(),
        ]);
    }
}
